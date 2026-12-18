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

namespace BackOfficeDefaultTwigBundle\Tests\Query;

use BackOfficeDefaultTwigBundle\Service\Admin\DataTransferPairs;
use BackOfficeDefaultTwigBundle\Tests\Support\QueryCounter;
use Thelia\Core\Security\SecurityContext;
use Thelia\Domain\DataTransfer\Import\ExportFileImportInterface;
use Thelia\Domain\DataTransfer\Import\Type\ProductPricesImport;
use Thelia\Model\ExportQuery;
use Thelia\Model\Import;
use Thelia\Model\ImportQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\IntegrationTestCase;

/**
 * The links of the import and export lists are read in a fixed number of queries: the imports with
 * their titles, then the exports they name with theirs, whatever the number of links.
 */
final class DataTransferPairsQueriesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!interface_exists(ExportFileImportInterface::class)) {
            self::markTestSkipped('This core declares no export read back by an import.');
        }

        static::getContainer()->get(SecurityContext::class)->setAdminUser((new FixtureFactory($this->getPropelConnection()))->admin());
    }

    public function testTheLinksCostTheSameQueriesWhateverTheirNumber(): void
    {
        $pairs = static::getContainer()->get(DataTransferPairs::class);

        // A first call reads what any screen reads once (the rights of the administrator).
        $this->queries($pairs);
        $before = $this->queries($pairs);
        self::assertCount(2, $pairs->exportsByImport('fr_FR'), 'The two pairs of the core.');

        foreach (['a', 'b', 'c'] as $suffix) {
            $this->anotherPricesImport('test.import.prices_'.$suffix);
        }

        self::assertCount(5, $pairs->exportsByImport('fr_FR'), 'Three more imports read the prices export.');
        self::assertCount(4, $pairs->importsByExport('fr_FR')[(int) $this->pricesExportId()] ?? []);
        self::assertSame($before, $this->queries($pairs), 'No query per link.');
        self::assertSame(4, $before, 'For each list, the imports, then the exports they name.');
    }

    private function queries(DataTransferPairs $pairs): int
    {
        return QueryCounter::count(static function () use ($pairs): void {
            foreach ($pairs->exportsByImport('fr_FR') as $link) {
                self::assertNotSame('', $link['title']);
            }

            foreach ($pairs->importsByExport('fr_FR') as $links) {
                foreach ($links as $link) {
                    self::assertNotSame('', $link['title']);
                }
            }
        });
    }

    private function anotherPricesImport(string $ref): void
    {
        $prices = ImportQuery::create()->findOneByRef('thelia.import.price') ?? throw new \LogicException('The prices import is not declared.');

        $import = new Import();
        $import
            ->setRef($ref)
            ->setHandleClass(ProductPricesImport::class)
            ->setImportCategoryId($prices->getImportCategoryId())
            ->setLocale('fr_FR')
            ->setTitle('Prix '.$ref)
            ->save($this->getPropelConnection());
    }

    private function pricesExportId(): int
    {
        return (int) ExportQuery::create()->findOneByRef('thelia.export.prices')?->getId();
    }
}
