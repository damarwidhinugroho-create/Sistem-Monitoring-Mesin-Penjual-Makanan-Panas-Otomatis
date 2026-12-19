<div class="data-table-wrap">
    <table {{ $attributes->class('data-table') }}>
        @if ($headers)
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        <th scope="col">
                            @if (is_array($header))
                                <span class="data-table__header-cell">
                                    <span>{{ $header['label'] }}</span>
                                    @if (!empty($header['options']))
                                        <select
                                            class="inventory__table-filter"
                                            data-inventory-sort="{{ $header['value'] }}"
                                            aria-label="{{ $header['label'] }}"
                                        >
                                            @foreach ($header['options'] as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                </span>
                            @else
                                {{ $header }}
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
        @endif
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
