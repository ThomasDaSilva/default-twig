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

namespace BackOfficeDefaultTwigBundle\Tests\Unit\UiComponents;

use BackOfficeDefaultTwigBundle\UiComponents\DataTable\DataTable;
use PHPUnit\Framework\TestCase;

/** The ids the header hook is told: those of the rows, in their order, a row without an id left out. */
final class DataTableRowIdsTest extends TestCase
{
    public function testTheIdsOfTheRowsInTheirOrder(): void
    {
        $table = new DataTable();
        $table->rows = [['id' => 12, 'ref' => 'A'], ['ref' => 'no id'], ['id' => 'ORD-3'], ['id' => null], ['id' => 4]];

        self::assertSame([12, 'ORD-3', 4], $table->getRowIds());
    }

    public function testNoRowsNoIds(): void
    {
        self::assertSame([], (new DataTable())->getRowIds());
    }
}
