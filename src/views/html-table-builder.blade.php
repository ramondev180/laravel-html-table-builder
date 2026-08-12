<table{!! $tableAttrs !!}>
    <thead{!! $theadAttrs !!}>
        <tr>
            @foreach ($columns as $column)
                @php [$key, $label] = is_array($column) ? $column : [$column, $column]; @endphp
                <th>{!! $label !!}</th>
            @endforeach
        </tr>
    </thead>
    <tbody{!! $tbodyAttrs !!}>
        @forelse ($rows as $index => $row)
            <tr{!! $rowAttrs->get($index) !!}>
                @foreach ($columns as $column)
                    @php $key = is_array($column) ? $column[0] : $column; @endphp
                    <td{!! $cellAttrs->get("{$index}.{$key}") !!}>
                        @if ($shouldEscape($key))
                            {{ $row[$key] ?? '' }}
                        @else
                            {!! $row[$key] ?? '' !!}
                        @endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ $columnCount }}"{!! $emptyAttrs !!}>
                    @if ($emptyEscape)
                        {{ $emptyMessage }}
                    @else
                        {!! $emptyMessage !!}
                    @endif
                </td>
            </tr>
        @endforelse
    </tbody>
</table>

@if ($pagination['enabled'] && $pagination['showControls'] && $pagination['lastPage'] > 1)
    <nav aria-label="Table pagination"{!! $pagination['navAttrs'] !!}>
        <ul class="data-table-pagination"{!! $pagination['listAttrs'] !!}>
            <li>
                <a href="{{ $pageUrl(max(1, $pagination['currentPage'] - 1)) }}"
                   {!! $pagination['linkAttrs'] !!}
                   @if ($pagination['currentPage'] <= 1) aria-disabled="true" @endif>
                    {{ $pagination['previousLabel'] }}
                </a>
            </li>

            @foreach ($pagination['pages'] as $page)
                <li>
                    @if ($page === '...')
                        <span class="data-table-pagination-ellipsis" aria-hidden="true">&hellip;</span>
                    @else
                        <a href="{{ $pageUrl($page) }}"
                           {!! $pagination['linkAttrs'] !!}
                           @if ($page === $pagination['currentPage']) aria-current="page" @endif>
                            {{ $page }}
                        </a>
                    @endif
                </li>
            @endforeach

            <li>
                <a href="{{ $pageUrl(min($pagination['lastPage'], $pagination['currentPage'] + 1)) }}"
                   {!! $pagination['linkAttrs'] !!}
                   @if ($pagination['currentPage'] >= $pagination['lastPage']) aria-disabled="true" @endif>
                    {{ $pagination['nextLabel'] }}
                </a>
            </li>
        </ul>
    </nav>
@endif