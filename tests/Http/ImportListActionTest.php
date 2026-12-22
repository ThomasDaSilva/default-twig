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

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The main action of the import and export lists reads as a direct action, not as a menu:
 * its label shows without hovering, and the title of the row opens the same page.
 */
final class ImportListActionTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped(
                'The Twig back-office is not the active admin template of the test shop: its routes are not registered.',
            );
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheImportActionHasTheUploadIconNotTheThreeDots(): void
    {
        $crawler = $this->client->request('GET', '/admin/import');

        self::assertResponseStatusCodeSame(200);
        $actions = $crawler->filter('a.bo-action--upload');
        self::assertGreaterThan(0, $actions->count(), 'Every import has its Import action.');
        self::assertCount(0, $crawler->filter('a.bo-action--custom'), 'No import action is drawn as a menu.');
        self::assertCount($actions->count(), $actions->filter('.bi-upload'));
    }

    public function testTheImportActionShowsItsLabelWithoutHovering(): void
    {
        $crawler = $this->client->request('GET', '/admin/import');

        self::assertResponseStatusCodeSame(200);
        $this->assertEveryActionShowsItsLabel($crawler->filter('a.bo-action--upload'));
    }

    public function testTheCsvTemplateStaysASecondaryGlyphOnlyAction(): void
    {
        $crawler = $this->client->request('GET', '/admin/import');

        self::assertResponseStatusCodeSame(200);
        $templates = $crawler->filter('a.bo-action--download');
        self::assertGreaterThan(0, $templates->count(), 'The test shop has an import with a CSV template.');
        $templates->each(static function (Crawler $template): void {
            self::assertStringContainsString('btn-outline-secondary', (string) $template->attr('class'));
            self::assertCount(1, $template->filter('.visually-hidden'), 'The template link keeps its glyph alone.');
            self::assertNotSame('', (string) $template->attr('title'));
        });
    }

    public function testTheTitleOfAnImportOpensItsPage(): void
    {
        $crawler = $this->client->request('GET', '/admin/import');

        self::assertResponseStatusCodeSame(200);
        $this->assertEveryTitleOpensTheRowPage($crawler, 'import-title-link', 'a.bo-action--upload');
    }

    public function testTheExportActionShowsItsLabelWithoutHovering(): void
    {
        $crawler = $this->client->request('GET', '/admin/export');

        self::assertResponseStatusCodeSame(200);
        $this->assertEveryActionShowsItsLabel($crawler->filter('a.bo-action--download'));
    }

    public function testTheTitleOfAnExportOpensItsPage(): void
    {
        $crawler = $this->client->request('GET', '/admin/export');

        self::assertResponseStatusCodeSame(200);
        $this->assertEveryTitleOpensTheRowPage($crawler, 'export-title-link', 'a.bo-action--download');
    }

    private function assertEveryActionShowsItsLabel(Crawler $actions): void
    {
        self::assertGreaterThan(0, $actions->count());
        $actions->each(static function (Crawler $action): void {
            self::assertCount(0, $action->filter('.visually-hidden'), 'The label is not reserved to screen readers.');
            self::assertNotSame('', trim($action->text()), 'The action carries a visible text.');
        });
    }

    private function assertEveryTitleOpensTheRowPage(Crawler $crawler, string $titleTestId, string $actionSelector): void
    {
        $rows = $crawler->filter('tbody tr')->reduce(static fn (Crawler $row): bool => $row->filter($actionSelector)->count() > 0);
        self::assertGreaterThan(0, $rows->count());
        $rows->each(static function (Crawler $row) use ($titleTestId, $actionSelector): void {
            $title = $row->filter('[data-testid="'.$titleTestId.'"]');
            self::assertCount(1, $title, 'The title of the row is a link.');
            self::assertNotSame('', trim($title->text()));
            self::assertSame($row->filter($actionSelector)->attr('href'), $title->attr('href'));
        });
    }
}
