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

namespace BackOfficeDefaultTwigBundle\Tests\Http;

use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\DataTransfer\Import\ExportFileImportInterface;
use Thelia\Model\Admin;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Export;
use Thelia\Model\ExportQuery;
use Thelia\Model\Import;
use Thelia\Model\ImportQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * Tools > Imports and Tools > Exports link an import to the export whose file it reads back, both
 * ways, on the lists and on the pages: only for the pairs an import declares, only towards a screen
 * the administrator may open, and not towards an export that is gone.
 */
final class DataTransferPairsScreenTest extends WebIntegrationTestCase
{
    private const string TO_EXPORT = 'a[data-testid="import-source-export-link"]';

    private const string TO_IMPORT = 'a[data-testid="export-reimport-link"]';

    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        if (!interface_exists(ExportFileImportInterface::class)) {
            self::markTestSkipped('This core declares no export read back by an import.');
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->factory = new FixtureFactory($this->getPropelConnection());
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testThePricesAndTheSupplierLinksImportsLinkToTheirExportAndBack(): void
    {
        $this->loginAs($this->factory->admin());

        foreach (['thelia.import.price' => 'thelia.export.prices', 'thelia.import.supplier_links' => 'thelia.export.supplier_links'] as $importRef => $exportRef) {
            $import = $this->import($importRef);
            $export = $this->export($exportRef);

            self::assertContains($this->exportUrl($export), $this->links('/admin/import', self::TO_EXPORT), $importRef.' on the list of the imports');
            self::assertSame([$this->exportUrl($export)], $this->links($this->importUrl($import), self::TO_EXPORT), $importRef.' on its page');
            self::assertContains($this->importUrl($import), $this->links('/admin/export', self::TO_IMPORT), $exportRef.' on the list of the exports');
            self::assertSame([$this->importUrl($import)], $this->links($this->exportUrl($export), self::TO_IMPORT), $exportRef.' on its page');
        }

        $list = $this->client->request('GET', '/admin/import')->html();
        self::assertStringContainsString('<em>'.$this->title($this->export('thelia.export.prices')).'</em>', $list, 'The link names the export.');
        self::assertStringNotContainsString('<strong>'.$this->import('thelia.import.price')->getId().' - ', $list, 'The lists no longer number their entries.');
    }

    public function testAnImportOrAnExportWithoutAPairShowsNoLink(): void
    {
        $this->loginAs($this->factory->admin());

        self::assertSame([], $this->links($this->importUrl($this->import('thelia.import.stock')), self::TO_EXPORT));
        self::assertSame([], $this->links($this->exportUrl($this->export('thelia.export.orders')), self::TO_IMPORT));
        self::assertCount(2, $this->links('/admin/import', self::TO_EXPORT), 'Only the two pairs of the core are linked.');
    }

    public function testAnAdministratorWhoSeesTheImportsButNotTheExportsGetsNoLinkToAnExport(): void
    {
        $this->loginAs($this->factory->restrictedAdmin([AdminResources::IMPORT => [AccessManager::VIEW]]));

        self::assertSame([], $this->links('/admin/import', self::TO_EXPORT));
        self::assertSame([], $this->links($this->importUrl($this->import('thelia.import.price')), self::TO_EXPORT));
    }

    public function testAnAdministratorWhoSeesTheExportsButNotTheImportsGetsNoLinkToAnImport(): void
    {
        $this->loginAs($this->factory->restrictedAdmin([AdminResources::EXPORT => [AccessManager::VIEW]]));

        self::assertSame([], $this->links('/admin/export', self::TO_IMPORT));
        self::assertSame([], $this->links($this->exportUrl($this->export('thelia.export.prices')), self::TO_IMPORT));
    }

    public function testAnImportOfAResourceTheAdministratorDoesNotHoldIsNotLinkedFromItsExport(): void
    {
        // The supplier links export needs the purchase prices, its import the suppliers.
        $this->loginAs($this->factory->restrictedAdmin([
            AdminResources::IMPORT => [AccessManager::VIEW],
            AdminResources::EXPORT => [AccessManager::VIEW],
            AdminResources::PURCHASE_PRICE => [AccessManager::VIEW],
        ]));

        self::assertSame([], $this->links($this->exportUrl($this->export('thelia.export.supplier_links')), self::TO_IMPORT));
        self::assertSame([$this->importUrl($this->import('thelia.import.price'))], $this->links($this->exportUrl($this->export('thelia.export.prices')), self::TO_IMPORT));
    }

    public function testAnImportWhoseExportIsGoneShowsWithoutLinkNorError(): void
    {
        $this->loginAs($this->factory->admin());
        $import = $this->import('thelia.import.price');
        $prices = $this->export('thelia.export.prices');
        $suppliers = $this->export('thelia.export.supplier_links');

        // One export removed, the other left behind by a removed module.
        $prices->setRef('thelia.export.prices.removed')->save($this->getPropelConnection());
        $suppliers->setHandleClass('Removed\\Module\\Export')->save($this->getPropelConnection());

        self::assertSame([], $this->links('/admin/import', self::TO_EXPORT));
        self::assertSame([], $this->links($this->importUrl($import), self::TO_EXPORT));
        self::assertSame([], $this->links($this->importUrl($this->import('thelia.import.supplier_links')), self::TO_EXPORT));
    }

    /**
     * @return list<string> the targets of the links the page shows
     */
    private function links(string $url, string $selector): array
    {
        $page = $this->client->request('GET', $url);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $url);

        return array_values(array_map(static fn (?string $href): string => (string) $href, $page->filter($selector)->extract(['href'])));
    }

    private function loginAs(Admin $admin): void
    {
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    private function import(string $ref): Import
    {
        return ImportQuery::create()->findOneByRef($ref) ?? throw new \LogicException(\sprintf('The import %s is not declared.', $ref));
    }

    private function export(string $ref): Export
    {
        return ExportQuery::create()->findOneByRef($ref) ?? throw new \LogicException(\sprintf('The export %s is not declared.', $ref));
    }

    private function importUrl(Import $import): string
    {
        return '/admin/import/'.$import->getId();
    }

    private function exportUrl(Export $export): string
    {
        return '/admin/export/'.$export->getId();
    }

    private function title(Export $export): string
    {
        $export->setLocale('en_US');

        return htmlspecialchars((string) $export->getTitle());
    }
}
