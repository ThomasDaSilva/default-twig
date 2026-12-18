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

namespace BackOfficeDefaultTwigBundle\Repository;

use BackOfficeDefaultTwigBundle\Service\Admin\ImportTemplateBuilder;
use BackOfficeDefaultTwigBundle\Service\I18n\EditLocaleResolver;
use Symfony\Component\HttpFoundation\Request;
use Thelia\Model\Export;
use Thelia\Model\ExportCategory;
use Thelia\Model\ExportCategoryQuery;
use Thelia\Model\ExportJob;
use Thelia\Model\ExportJobQuery;
use Thelia\Model\ExportQuery;
use Thelia\Model\Import;
use Thelia\Model\ImportCategory;
use Thelia\Model\ImportCategoryQuery;
use Thelia\Model\ImportJob;
use Thelia\Model\ImportJobQuery;
use Thelia\Model\ImportQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;

/**
 * Localized export/import catalogues for the data-transfer back-office screens, and
 * the jobs they were run as. Each category carries its ordered definitions so the
 * controller stays thin.
 */
final readonly class DataTransferRepository
{
    public function __construct(
        private ImportTemplateBuilder $importTemplateBuilder,
        private EditLocaleResolver $editLocale,
    ) {
    }

    public function findExportIdByRef(string $ref): ?int
    {
        $export = ExportQuery::create()->findOneByRef($ref);

        return null === $export ? null : (int) $export->getId();
    }

    /**
     * The exports of these refs, shown in the locale: one query, whatever their number.
     *
     * @param list<string> $refs
     *
     * @return array<string, Export> by ref, the refs no export has left out
     */
    public function findExportsByRefs(array $refs, string $locale): array
    {
        if ([] === $refs) {
            return [];
        }

        $exports = [];
        foreach (ExportQuery::create()->filterByRef($refs)->joinWithI18n($locale)->find() as $export) {
            $this->showIn($export, $locale);
            $exports[(string) $export->getRef()] = $export;
        }

        return $exports;
    }

    /**
     * Every import, in the order of the list, shown in the locale: one query.
     *
     * @return list<Import>
     */
    public function findImports(string $locale): array
    {
        $imports = self::listOf(ImportQuery::create()->joinWithI18n($locale)->orderByImportCategoryId()->orderByPosition()->find());

        foreach ($imports as $import) {
            $this->showIn($import, $locale);
        }

        return $imports;
    }

    /**
     * @param (callable(Export): bool)|null $mayRun keeps the exports the administrator may run; every export when null
     *
     * @return list<array{id: int, title: string, exports: list<array{id: int, ref: string, title: string, description: string, position: int, handler_available: bool}>}>
     */
    public function findExportCatalogue(string $locale, ?callable $mayRun = null): array
    {
        $categories = [];
        foreach (ExportCategoryQuery::create()->orderByPosition()->find() as $category) {
            $this->showIn($category, $locale);
            $exports = [];
            foreach (ExportQuery::create()->filterByExportCategoryId($category->getId())->orderByPosition()->find() as $export) {
                // An export of a resource the administrator does not hold is not listed.
                if (null !== $mayRun && !$mayRun($export)) {
                    continue;
                }
                $this->showIn($export, $locale);
                $exports[] = [
                    'id' => (int) $export->getId(),
                    'ref' => (string) $export->getRef(),
                    'title' => (string) $export->getTitle(),
                    'description' => (string) $export->getDescription(),
                    'position' => (int) $export->getPosition(),
                    'handler_available' => $export->isHandlerAvailable(),
                ];
            }
            $categories[] = [
                'id' => (int) $category->getId(),
                'title' => (string) $category->getTitle(),
                'exports' => $exports,
            ];
        }

        return $categories;
    }

    /**
     * @param (callable(Import): bool)|null $mayView keeps the imports the administrator may open; every import when null
     *
     * @return list<array{id: int, title: string, imports: list<array{id: int, ref: string, title: string, description: string, position: int, has_template: bool}>}>
     */
    public function findImportCatalogue(string $locale, ?callable $mayView = null): array
    {
        $categories = [];
        foreach (ImportCategoryQuery::create()->orderByPosition()->find() as $category) {
            $this->showIn($category, $locale);
            $imports = [];
            foreach (ImportQuery::create()->filterByImportCategoryId($category->getId())->orderByPosition()->find() as $import) {
                // An import of a resource the administrator does not hold is not listed.
                if (null !== $mayView && !$mayView($import)) {
                    continue;
                }
                $this->showIn($import, $locale);
                $imports[] = [
                    'id' => (int) $import->getId(),
                    'ref' => (string) $import->getRef(),
                    'title' => (string) $import->getTitle(),
                    'description' => (string) $import->getDescription(),
                    'position' => (int) $import->getPosition(),
                    'has_template' => $this->importTemplateBuilder->columnsFor($import) !== [],
                    'handler_available' => $import->isHandlerAvailable(),
                ];
            }
            $categories[] = [
                'id' => (int) $category->getId(),
                'title' => (string) $category->getTitle(),
                'imports' => $imports,
            ];
        }

        return $categories;
    }

    public function findExportJob(int $jobId): ?ExportJob
    {
        return ExportJobQuery::create()->findPk($jobId);
    }

    public function findImportJob(int $jobId): ?ImportJob
    {
        return ImportJobQuery::create()->findPk($jobId);
    }

    /**
     * The last jobs of every administrator, or of one only, each with the title of its export in
     * the given language (the language of the interface); the shop's default language
     * stands in for a export that has no title there.
     *
     * @return list<ExportJob>
     */
    public function findRecentExportJobs(int $limit, ?int $authorId = null, bool $everyAuthor = false, ?string $locale = null): array
    {
        $defaultLocale = $this->defaultLocale();
        $locale ??= $defaultLocale;
        // The export and its title come with each job: one query for the list.
        $query = ExportJobQuery::create()
            ->joinWithExport()
            ->useExportQuery()
                ->joinWithI18n($locale)
            ->endUse()
            ->orderByCreatedAt('desc')
            ->orderById('desc')
            ->limit($limit);

        if (!$everyAuthor) {
            // A job whose author is gone, or an administrator not signed in, sees none.
            $query->filterByAdminId($authorId ?? 0);
        }

        $jobs = self::listOf($query->find());

        foreach ($jobs as $job) {
            $this->showIn($job->getExport(), $locale, $defaultLocale);
        }

        return $jobs;
    }

    /**
     * The last jobs of every administrator, or of one only, each with the title of its import in
     * the given language (the language of the interface); the shop's default language
     * stands in for a import that has no title there.
     *
     * @return list<ImportJob>
     */
    public function findRecentImportJobs(int $limit, ?int $authorId = null, bool $everyAuthor = false, ?string $locale = null): array
    {
        $defaultLocale = $this->defaultLocale();
        $locale ??= $defaultLocale;
        // The import and its title come with each job: one query for the list.
        $query = ImportJobQuery::create()
            ->joinWithImport()
            ->useImportQuery()
                ->joinWithI18n($locale)
            ->endUse()
            ->orderByCreatedAt('desc')
            ->orderById('desc')
            ->limit($limit);

        if (!$everyAuthor) {
            // A job whose author is gone, or an administrator not signed in, sees none.
            $query->filterByAdminId($authorId ?? 0);
        }

        $jobs = self::listOf($query->find());

        foreach ($jobs as $job) {
            $this->showIn($job->getImport(), $locale, $defaultLocale);
        }

        return $jobs;
    }

    /**
     * The languages a launch form offers, in their order.
     *
     * @return list<Lang>
     */
    public function languages(): array
    {
        return self::listOf(LangQuery::create()->orderByPosition()->find());
    }

    public function findLanguage(int $id): ?Lang
    {
        return LangQuery::create()->findPk($id);
    }

    /**
     * The locale the screens show the exports and imports in: the language of the
     * interface, the shop's default language when there is no request. They are lookup
     * lists, not content the administrator edits.
     */
    public function displayLocale(?Request $request): string
    {
        return $request?->getLocale() ?? $this->defaultLocale();
    }

    /**
     * The language the administrator edits in, the shop's default language when there is no request.
     */
    public function editLocale(?Request $request): string
    {
        if (null === $request) {
            return $this->defaultLocale();
        }

        return $this->editLocale->resolveFromRequest($request)->getLocale() ?? $this->defaultLocale();
    }

    /**
     * Shows an export, an import or a category in a locale; the shop's default language
     * stands in when it has no title there, so a screen never goes blank.
     */
    public function showIn(Export|Import|ExportCategory|ImportCategory $definition, string $locale, ?string $defaultLocale = null): void
    {
        $definition->setLocale($locale);
        if ('' === (string) $definition->getTitle()) {
            $definition->setLocale($defaultLocale ?? $this->defaultLocale());
        }
    }

    /**
     * The shop's default language.
     */
    public function defaultLocale(): string
    {
        return (string) (LangQuery::create()->findOneByByDefault(1)?->getLocale() ?? 'en_US');
    }

    /**
     * @template T of object
     *
     * @param iterable<T> $rows
     *
     * @return list<T>
     */
    private static function listOf(iterable $rows): array
    {
        $list = [];
        foreach ($rows as $row) {
            $list[] = $row;
        }

        return $list;
    }
}
