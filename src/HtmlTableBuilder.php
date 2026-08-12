<?php

namespace Ramondev\HtmlTableBuilder;

use Illuminate\Database\Eloquent\Collection;

/**
 * Class HtmlTableBuilder
 *
 * Builds and renders an HTML table from an array or Eloquent collection.
 * Supports dynamic columns, per-column formatting/labels, per-row and
 * per-cell HTML attributes, and configurable output escaping.
 */
class HtmlTableBuilder
{
    /** @var array Raw source data: one associative array per row. */
    private array $data;

    /** @var array Columns to render. Each entry is "key" or ["key", "label"]. */
    private array $columns;

    /** @var array Rows narrowed down to the selected columns. */
    private array $rows;

    private string $tableAttrs = '';
    private string $theadAttrs = '';
    private string $tbodyAttrs = '';

    private AttributeBag $rowAttrs;
    private AttributeBag $cellAttrs;

    /** @var bool|array<string, bool> Escape output globally, or per column key. */
    private bool|array $escapeOutput = true;

    /** @var int|null Rows per page. Null means pagination is disabled. */
    private ?int $perPage = null;

    /** @var int Current page (1-indexed), used when pagination is enabled. */
    private int $currentPage = 1;

    /** @var string Query string key used for the page number in pagination links. */
    private string $pageName = 'page';

    /** @var string Label for the "previous page" link. */
    private string $paginationPreviousLabel = 'Previous';

    /** @var string Label for the "next page" link. */
    private string $paginationNextLabel = 'Next';

    /** @var int How many page numbers to show on each side of the current page before collapsing to "...". */
    private int $paginationOnEachSide = 3;

    /** @var bool Whether to render the built-in pagination controls under the table. */
    private bool $paginationShowControls = true;

    private string $paginationNavAttrs = '';
    private string $paginationListAttrs = '';
    private string $paginationLinkAttrs = '';

    /** @var string Message (or HTML) shown in place of rows when there is no data. */
    private string $emptyStateMessage = 'No data available.';

    /** @var bool Whether the empty state message is escaped when rendered. */
    private bool $emptyStateEscape = true;

    /** @var string HTML attributes for the empty state's <td>. */
    private string $emptyStateAttrs = '';

    public function __construct(array|object $data)
    {
        $this->data = $data instanceof Collection ? $data->toArray() : (array) $data;
        $this->rowAttrs = new AttributeBag();
        $this->cellAttrs = new AttributeBag();
        $this->columns = $this->getAllColumns();
        $this->rows = $this->buildRows();
    }

    // -----------------------------------------------------------------
    // Columns
    // -----------------------------------------------------------------

    public function setColumns(array $columns): void
    {
        $this->columns = $columns;
        $this->rows = $this->buildRows();
    }

    public function appendColumn(array $columns): void
    {
        $this->columns = [...$this->columns, ...$columns];
        $this->rows = $this->buildRows();
    }

    public function removeColumns(array $columns): void
    {
        $this->columns = array_values(array_diff($this->columns, $columns));
        $this->rows = $this->buildRows();
    }

    /**
     * Transform each column's display label (not its key) via a callback.
     */
    public function tableHeadFormat(callable $callback): void
    {
        $this->columns = collect($this->columns)->map(function ($column) use ($callback) {
            [$key, $label] = $this->normalizeColumn($column);
            return [$key, $callback($label)];
        })->toArray();
    }

    // -----------------------------------------------------------------
    // Row / cell data
    // -----------------------------------------------------------------

    /**
     * Override a column's rendered value per row via a callback.
     * The callback receives the original row (as an object) and its index.
     */
    public function columnFormat(string $key, callable $callback): void
    {
        foreach ($this->rows as $i => $row) {
            $this->rows[$i][$key] = $callback((object) $this->data[$i], $i);
        }
    }

    /**
     * Iterate the raw source data, giving the callback access to $this
     * so it can configure columns/attributes/formatting per row.
     */
    public function each(callable $callback): void
    {
        foreach ($this->data as $key => $value) {
            $callback($this, $key, $value);
        }
    }

    // -----------------------------------------------------------------
    // Pagination
    // -----------------------------------------------------------------

    /**
     * Enable pagination. Defaults to reading the current page from the
     * request's query string (using the configured page name), so this
     * works out of the box with plain "?page=2" links.
     */
    public function paginate(int $perPage, ?int $page = null): void
    {
        $this->perPage = max(1, $perPage);
        $this->currentPage = max(1, $page ?? (int) request()->query($this->pageName, 1));
    }

    /**
     * Change the query string key used for pagination links.
     * Useful when a page has more than one paginated table.
     */
    public function setPaginationPageName(string $name): void
    {
        $this->pageName = $name;
    }

    /**
     * Customize the "previous" / "next" link text.
     */
    public function setPaginationLabels(string $previous, string $next): void
    {
        $this->paginationPreviousLabel = $previous;
        $this->paginationNextLabel = $next;
    }

    /**
     * How many page numbers to show on each side of the current page
     * before collapsing the rest into "...". Default is 3.
     */
    public function setPaginationWindow(int $onEachSide): void
    {
        $this->paginationOnEachSide = max(1, $onEachSide);
    }

    /** HTML attributes for the <nav> wrapping the pagination controls. */
    public function setPaginationNavAttr(array $attrs): void
    {
        $this->paginationNavAttrs = $this->attrString($attrs);
    }

    /** HTML attributes for the pagination <ul>. */
    public function setPaginationListAttr(array $attrs): void
    {
        $this->paginationListAttrs = $this->attrString($attrs);
    }

    /** HTML attributes applied to every pagination <a> link. */
    public function setPaginationLinkAttr(array $attrs): void
    {
        $this->paginationLinkAttrs = $this->attrString($attrs);
    }

    /**
     * Hide the built-in pagination controls (e.g. to build your own from
     * getPaginationMeta()) while still slicing rows to the current page.
     */
    public function hidePaginationControls(): void
    {
        $this->paginationShowControls = false;
    }

    /**
     * Expose pagination state for building a custom pagination UI.
     */
    public function getPaginationMeta(): array
    {
        return $this->paginationMeta();
    }

    private function paginatedRows(): array
    {
        if ($this->perPage === null) {
            return $this->rows;
        }

        [$currentPage] = $this->resolvePagination();
        $offset = ($currentPage - 1) * $this->perPage;

        return array_slice($this->rows, $offset, $this->perPage, true);
    }

    private function paginationMeta(): array
    {
        if ($this->perPage === null) {
            return ['enabled' => false];
        }

        [$currentPage, $lastPage, $total] = $this->resolvePagination();

        return [
            'enabled'       => true,
            'showControls'  => $this->paginationShowControls,
            'perPage'       => $this->perPage,
            'currentPage'   => $currentPage,
            'lastPage'      => $lastPage,
            'total'         => $total,
            'previousLabel' => $this->paginationPreviousLabel,
            'nextLabel'     => $this->paginationNextLabel,
            'pages'         => $this->paginationPages($currentPage, $lastPage),
            'navAttrs'      => $this->paginationNavAttrs,
            'listAttrs'     => $this->paginationListAttrs,
            'linkAttrs'     => $this->paginationLinkAttrs,
        ];
    }

    /**
     * Resolve the current page, last page, and total row count together so
     * they can never disagree. currentPage is clamped to [1, lastPage] —
     * a stale "?page=9" from before a filter/perPage change no longer
     * points past the end of the data.
     *
     * @return array{0: int, 1: int, 2: int} [$currentPage, $lastPage, $total]
     */
    private function resolvePagination(): array
    {
        $total = count($this->rows);
        $lastPage = max(1, (int) ceil($total / $this->perPage));
        $currentPage = min(max(1, $this->currentPage), $lastPage);

        return [$currentPage, $lastPage, $total];
    }

    /**
     * Build a windowed list of page numbers with "..." gaps, e.g.
     * [1, '...', 4, 5, 6, '...', 12] instead of listing every page.
     *
     * @return array<int, int|string>
     */
    private function paginationPages(int $current, int $last): array
    {
        $onEachSide = $this->paginationOnEachSide;

        if ($last <= ($onEachSide * 2) + 4) {
            return range(1, $last);
        }

        $pages = [1];

        if ($current - $onEachSide > 2) {
            $pages[] = '...';
        }

        $start = max(2, $current - $onEachSide);
        $end = min($last - 1, $current + $onEachSide);

        for ($page = $start; $page <= $end; $page++) {
            $pages[] = $page;
        }

        if ($current + $onEachSide < $last - 1) {
            $pages[] = '...';
        }

        $pages[] = $last;

        return $pages;
    }

    // -----------------------------------------------------------------
    // Empty state
    // -----------------------------------------------------------------

    /**
     * Configure the row rendered when there is no data (or the current page is empty).
     *
     * @param string $message Plain text, or HTML if $escape is false.
     * @param array $attrs HTML attributes for the empty state's <td> (e.g. ['class' => '...']).
     * @param bool $escape Set false to render $message as raw HTML (e.g. an icon + text).
     */
    public function emptyState(string $message, array $attrs = [], bool $escape = true): void
    {
        $this->emptyStateMessage = $message;
        $this->emptyStateAttrs = $this->attrString($attrs);
        $this->emptyStateEscape = $escape;
    }

    // -----------------------------------------------------------------
    // Output escaping
    // -----------------------------------------------------------------

    /**
     * Set output escaping. Call with just a bool to apply it to every column.
     * Pass a key (or array of keys) as the second argument to target specific
     * columns instead — no need to call this once per column.
     *
     *   $table->escapeOutput(false);                        // every column
     *   $table->escapeOutput(false, 'status');               // one column
     *   $table->escapeOutput(false, ['status', 'actions']);  // several columns at once
     */
    public function escapeOutput(bool $escape, string|array|null $key = null): void
    {
        if ($key === null) {
            $this->escapeOutput = $escape;
            return;
        }

        if (is_bool($this->escapeOutput)) {
            $this->escapeOutput = [];
        }

        foreach ((array) $key as $column) {
            $this->escapeOutput[$column] = $escape;
        }
    }

    private function shouldEscape(string $key): bool
    {
        if (is_bool($this->escapeOutput)) {
            return $this->escapeOutput;
        }

        return $this->escapeOutput[$key] ?? true;
    }

    // -----------------------------------------------------------------
    // HTML attributes
    // -----------------------------------------------------------------

    public function setTableAttr(array $attrs): void
    {
        $this->tableAttrs = $this->attrString($attrs);
    }

    public function setTableHeadAttr(array $attrs): void
    {
        $this->theadAttrs = $this->attrString($attrs);
    }

    public function setTableBodyAttr(array $attrs): void
    {
        $this->tbodyAttrs = $this->attrString($attrs);
    }

    public function setTableRowAttr(array $attrs, ?int $row = null): void
    {
        $row === null
            ? $this->rowAttrs->setDefault($attrs)
            : $this->rowAttrs->setFor((string) $row, $attrs);
    }

    public function setTableDataAttr(array $attrs, ?int $row = null, ?string $column = null): void
    {
        ($row === null && $column === null)
            ? $this->cellAttrs->setDefault($attrs)
            : $this->cellAttrs->setFor("{$row}.{$column}", $attrs);
    }

    private function attrString(array $attrs): string
    {
        if (empty($attrs)) {
            return '';
        }

        return ' ' . collect($attrs)
            ->map(fn ($value, $name) => sprintf('%s="%s"', $name, e($value)))
            ->implode(' ');
    }

    // -----------------------------------------------------------------
    // Rendering
    // -----------------------------------------------------------------

    public function render()
    {
        return view('views::html-table-builder', [
            'columns'      => $this->columns,
            'rows'         => $this->paginatedRows(),
            'columnCount'  => count($this->columns),
            'emptyMessage' => $this->emptyStateMessage,
            'emptyAttrs'   => $this->emptyStateAttrs,
            'emptyEscape'  => $this->emptyStateEscape,
            'pagination'   => $this->paginationMeta(),
            'pageUrl'      => fn (int $page) => request()->fullUrlWithQuery([$this->pageName => $page]),
            'tableAttrs'   => $this->tableAttrs,
            'theadAttrs'   => $this->theadAttrs,
            'tbodyAttrs'   => $this->tbodyAttrs,
            'rowAttrs'     => $this->rowAttrs,
            'cellAttrs'    => $this->cellAttrs,
            'shouldEscape' => fn (string $key) => $this->shouldEscape($key),
        ]);
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    private function getAllColumns(): array
    {
        return collect($this->data)
            ->flatMap(fn ($row) => array_keys($row))
            ->unique()
            ->values()
            ->toArray();
    }

    private function buildRows(): array
    {
        return collect($this->data)->map(
            fn ($row) => collect($this->columns)->mapWithKeys(function ($column) use ($row) {
                [$key] = $this->normalizeColumn($column);
                return array_key_exists($key, $row) ? [$key => $row[$key]] : [];
            })->toArray()
        )->toArray();
    }

    /**
     * @return array{0: string, 1: string} [$key, $label]
     */
    private function normalizeColumn(array|string $column): array
    {
        return is_array($column) ? [$column[0], $column[1]] : [$column, $column];
    }
}