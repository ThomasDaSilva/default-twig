<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BackOfficeDefaultTwigBundle\Service\Admin;

use BackOfficeDefaultTwigBundle\Repository\DataTransferRepository;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\DataTransfer\Import\ExportFileImportInterface;
use Thelia\Model\Export;
use Thelia\Model\Import;

/**
 * The links between an import and the export whose file it reads back, as the import declares
 * them: from the import, the export that gives a file to start from; from the export, the imports
 * that read its file again. A link is given only to an administrator who may open the screen it
 * leads to, and an export that is gone (its module removed) gives none. The exports of a page are
 * read in one query, whatever the number of links.
 */
final readonly class DataTransferPairs
{
    public function __construct(
        private AdminAccessChecker $access,
        private ExportAccess $exportAccess,
        private ImportAccess $importAccess,
        private DataTransferRepository $repository,
    ) {
    }

    /**
     * @return array{id: int, title: string}|null
     */
    public function exportOf(Import $import, string $locale): ?array
    {
        return $this->exportsByImport($locale, [$import])[(int) $import->getId()] ?? null;
    }

    /**
     * @return list<array{id: int, title: string}>
     */
    public function importsOf(Export $export, string $locale): array
    {
        return $this->importsByExport($locale)[(int) $export->getId()] ?? [];
    }

    /**
     * @param list<Import>|null $imports every import when null
     *
     * @return array<int, array{id: int, title: string}> by import id, the export to start from
     */
    public function exportsByImport(string $locale, ?array $imports = null): array
    {
        if (!$this->access->canView(AdminResources::EXPORT)) {
            return [];
        }

        $links = [];
        foreach ($this->exportsReadBy($imports ?? $this->repository->findImports($locale), $locale) as [$import, $export]) {
            if ($this->exportAccess->mayRun($export)) {
                $links[(int) $import->getId()] = ['id' => (int) $export->getId(), 'title' => (string) $export->getTitle()];
            }
        }

        return $links;
    }

    /**
     * @return array<int, list<array{id: int, title: string}>> by export id, the imports that read its file back
     */
    public function importsByExport(string $locale): array
    {
        if (!$this->access->canView(AdminResources::IMPORT)) {
            return [];
        }

        $links = [];
        foreach ($this->exportsReadBy($this->repository->findImports($locale), $locale) as [$import, $export]) {
            if ($this->importAccess->mayView($import)) {
                $links[(int) $export->getId()][] = ['id' => (int) $import->getId(), 'title' => (string) $import->getTitle()];
            }
        }

        return $links;
    }

    /**
     * Each import that declares the export it reads, with that export when it is still there; none
     * on a core without the declaration.
     *
     * @param list<Import> $imports
     *
     * @return list<array{0: Import, 1: Export}>
     */
    private function exportsReadBy(array $imports, string $locale): array
    {
        if (!interface_exists(ExportFileImportInterface::class)) {
            return [];
        }

        $declared = [];
        foreach ($imports as $import) {
            $class = ltrim((string) $import->getHandleClass(), '\\');

            if ($import->isHandlerAvailable() && is_subclass_of($class, ExportFileImportInterface::class)) {
                /** @var ExportFileImportInterface $handler */
                $handler = new $class();
                $declared[] = [$import, $handler->exportRef()];
            }
        }

        $exports = $this->repository->findExportsByRefs(array_values(array_unique(array_column($declared, 1))), $locale);

        $pairs = [];
        foreach ($declared as [$import, $ref]) {
            $export = $exports[$ref] ?? null;

            if (null !== $export && $export->isHandlerAvailable()) {
                $pairs[] = [$import, $export];
            }
        }

        return $pairs;
    }
}
