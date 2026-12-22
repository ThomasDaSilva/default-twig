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

namespace BackOfficeDefaultTwigBundle\Tests\Twig;

use BackOfficeDefaultTwigBundle\Twig\DataTableExtension;
use BackOfficeDefaultTwigBundle\UiComponents\DataTable\RowAction;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Test\IntegrationTestCase;
use Twig\Environment;

/**
 * An inline row action is a glyph whose label only reaches screen readers and the tooltip.
 * The main action of a row can show its label instead; every other action keeps its glyph alone.
 */
final class RowActionLabelTest extends IntegrationTestCase
{
    private const string CELL = '@BackOfficeDefaultTwig/components/DataTable/cells/actions.html.twig';

    public function testAnInlineActionShowsOnlyItsGlyphByDefault(): void
    {
        $action = $this->renderAction(new RowAction(kind: 'edit', label: 'Edit', href: '/admin/edit'));

        self::assertSame('Edit', $action->attr('title'));
        self::assertSame('Edit', $action->attr('aria-label'));
        self::assertSame('Edit', $action->filter('.visually-hidden')->text());
    }

    public function testAnInlineActionCanShowItsLabel(): void
    {
        $action = $this->renderAction(new RowAction(kind: 'upload', label: 'Import', href: '/admin/import/1', showLabel: true));

        self::assertCount(0, $action->filter('.visually-hidden'));
        self::assertNull($action->attr('aria-label'), 'The visible text names the link.');
        self::assertSame('Import', trim($action->text()));
        self::assertCount(1, $action->filter('.bi-upload'));
    }

    public function testADisabledActionCanShowItsLabel(): void
    {
        $action = $this->renderAction(new RowAction(kind: 'upload', label: 'Import', showLabel: true, disabledReason: 'No file'));

        self::assertSame('Import', trim($action->text()));
        self::assertSame('Import. No file', $action->attr('aria-label'));
    }

    private function renderAction(RowAction $action): Crawler
    {
        $twig = static::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $html = $twig->render(self::CELL, [
            'column' => (new DataTableExtension())->actionsColumn(),
            'row' => [],
            'value' => [$action],
        ]);

        return (new Crawler($html))->filter('.bo-action');
    }
}
