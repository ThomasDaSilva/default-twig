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

namespace BackOfficeDefaultTwigBundle\Twig;

use BackOfficeDefaultTwigBundle\UiComponents\DataTable\Column;
use BackOfficeDefaultTwigBundle\UiComponents\DataTable\ColumnKind;
use BackOfficeDefaultTwigBundle\UiComponents\DataTable\RowAction;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class DataTableExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('column', $this->textColumn(...)),
            new TwigFunction('column_text', $this->textColumn(...)),
            new TwigFunction('column_html', $this->htmlColumn(...)),
            new TwigFunction('column_toggle', $this->toggleColumn(...)),
            new TwigFunction('column_badge', $this->badgeColumn(...)),
            new TwigFunction('column_actions', $this->actionsColumn(...)),
            new TwigFunction('column_radio', $this->radioColumn(...)),
            new TwigFunction('column_select', $this->selectColumn(...)),
            new TwigFunction('column_position', $this->positionColumn(...)),
            new TwigFunction('row_action', $this->rowAction(...)),
            new TwigFunction('datatable_max_breakpoint', Column::maxVisibleFromBreakpoint(...)),
            new TwigFunction('datatable_max_collapse_breakpoint', RowAction::maxCollapseBelowBreakpoint(...)),
            new TwigFunction('datatable_sort_breakpoint', Column::maxSortableBreakpoint(...)),
        ];
    }

    /**
     * $leftToRight marks a value that reads left to right in every language - an amount,
     * a quantity with its unit: in a right-to-left page the browser would otherwise split
     * "1 076,40 €" at its spaces and paint the groups in reverse order.
     *
     * $wrap lets a free text written by a person - a reason, a note - break over several
     * lines: the cells of a grid stay on one line otherwise, and one long sentence would
     * push every other column out of sight. $wrapHead only breaks the header, for a short
     * value under a long title.
     */
    public function textColumn(string $key, string $label, string $cellAlign = 'start', ?string $sortKey = null, ?string $hideBelow = null, string $visibleFrom = 'always', bool $leftToRight = false, bool $wrap = false, bool $wrapHead = false, bool $labelHidden = false): Column
    {
        $options = array_filter(['left_to_right' => $leftToRight, 'wrap' => $wrap, 'wrap_head' => $wrapHead, 'label_hidden' => $labelHidden]);

        return new Column($key, $label, ColumnKind::TEXT, $cellAlign, $options, sortKey: $sortKey, hideBelow: $hideBelow, visibleFrom: $visibleFrom);
    }

    /**
     * $wrapHead breaks the header over several lines, for a short value under a long title.
     */
    public function htmlColumn(string $key, string $label, string $cellAlign = 'start', ?string $sortKey = null, ?string $hideBelow = null, string $visibleFrom = 'always', bool $wrapHead = false, bool $labelHidden = false): Column
    {
        return new Column($key, $label, ColumnKind::HTML, $cellAlign, array_filter(['wrap_head' => $wrapHead, 'label_hidden' => $labelHidden]), sortKey: $sortKey, hideBelow: $hideBelow, visibleFrom: $visibleFrom);
    }

    /**
     * Row checkbox driving the bulk-action toolbar. The header renders the
     * select-all box, so the label is only used as its accessible name.
     *
     * @param string|null $stateKey row key whose value the checkbox carries, for a
     *                              bulk action that only applies to some rows
     */
    public function selectColumn(
        string $key = '_select',
        string $label = 'Select',
        string $valueKey = 'id',
        ?string $labelKey = null,
        ?string $hideBelow = null,
        string $visibleFrom = 'always',
        ?string $stateKey = null,
    ): Column {
        return new Column(
            $key,
            $label,
            ColumnKind::SELECT,
            'center',
            ['value_key' => $valueKey, 'label_key' => $labelKey, 'state_key' => $stateKey],
            hideBelow: $hideBelow,
            visibleFrom: $visibleFrom,
        );
    }

    public function toggleColumn(
        string $key,
        string $label,
        ?string $urlKey,
        string $cellAlign = 'center',
        string $iconOn = 'bi-check-circle-fill text-success',
        string $iconOff = 'bi-circle text-secondary',
        ?string $sortKey = null,
        ?string $hideBelow = null,
        string $visibleFrom = 'always',
        bool $labelHidden = false,
    ): Column {
        return new Column(
            $key,
            $label,
            ColumnKind::TOGGLE,
            $cellAlign,
            ['url_key' => $urlKey, 'icon_on' => $iconOn, 'icon_off' => $iconOff] + self::labelHidden($labelHidden),
            $sortKey,
            $hideBelow,
            $visibleFrom,
        );
    }

    /**
     * @param array<scalar, string> $variants
     */
    public function badgeColumn(string $key, string $label, array $variants = [], string $cellAlign = 'start', ?string $labelKey = null, ?string $colorKey = null, ?string $sortKey = null, ?string $hideBelow = null, string $visibleFrom = 'always', ?string $noteKey = null, bool $labelHidden = false): Column
    {
        return new Column(
            $key,
            $label,
            ColumnKind::BADGE,
            $cellAlign,
            ['variants' => $variants, 'label_key' => $labelKey, 'color_key' => $colorKey] + (null === $noteKey ? [] : ['note_key' => $noteKey]) + self::labelHidden($labelHidden),
            $sortKey,
            $hideBelow,
            $visibleFrom,
        );
    }

    /**
     * Position of a row in a manually ordered list: arrows move it one step, and the
     * number opens a field to send it to any position. The table's <tbody> hosts the
     * bo-position controller, which knows where to post the move.
     */
    public function positionColumn(string $key, string $label, string $cellAlign = 'center', ?string $sortKey = null, ?string $hideBelow = null, string $visibleFrom = 'always', bool $labelHidden = false): Column
    {
        return new Column($key, $label, ColumnKind::POSITION, $cellAlign, self::labelHidden($labelHidden), sortKey: $sortKey, hideBelow: $hideBelow, visibleFrom: $visibleFrom);
    }

    public function actionsColumn(string $key = '_actions', string $label = 'Actions', string $cellAlign = 'end', string $visibleFrom = 'always', bool $labelHidden = false): Column
    {
        return new Column($key, $label, ColumnKind::ACTIONS, $cellAlign, self::labelHidden($labelHidden), visibleFrom: $visibleFrom);
    }

    public function radioColumn(
        string $key,
        string $label,
        string $name,
        string $valueKey = 'id',
        ?string $checkedWhenKey = null,
        ?string $labelKey = null,
        ?string $urlKey = null,
        string $cellAlign = 'center',
        ?string $hideBelow = null,
        string $visibleFrom = 'always',
        bool $labelHidden = false,
    ): Column {
        return new Column(
            $key,
            $label,
            ColumnKind::RADIO,
            $cellAlign,
            ['name' => $name, 'value_key' => $valueKey, 'checked_when_key' => $checkedWhenKey, 'label_key' => $labelKey, 'url_key' => $urlKey] + self::labelHidden($labelHidden),
            hideBelow: $hideBelow,
            visibleFrom: $visibleFrom,
        );
    }

    /**
     * The title of a column stays in the header for screen readers, out of sight: a column
     * whose content speaks for itself (a single "..." button) no longer takes the width of
     * its title.
     *
     * @return array{label_hidden?: true}
     */
    private static function labelHidden(bool $labelHidden): array
    {
        return $labelHidden ? ['label_hidden' => true] : [];
    }

    /**
     * @param string|array<string, mixed>|null $grantedSubject
     * @param array<string, scalar>            $dataAttributes
     */
    public function rowAction(
        string $kind,
        string $label,
        ?string $href = null,
        ?string $modalTarget = null,
        ?string $grantedAttribute = null,
        string|array|null $grantedSubject = null,
        array $dataAttributes = [],
        bool $inMenu = false,
        ?string $inlineFrom = null,
        bool $showLabel = false,
    ): RowAction {
        return new RowAction(
            kind: $kind,
            label: $label,
            href: $href,
            modalTarget: $modalTarget,
            grantedAttribute: $grantedAttribute,
            grantedSubject: $grantedSubject,
            dataAttributes: $dataAttributes,
            inMenu: $inMenu,
            inlineFrom: $inlineFrom,
            showLabel: $showLabel,
        );
    }
}
