{{-- Her hücre data-col taşır: üstteki "Sütunlar" kutularından kapatılan sütun ekranda ve PDF'te gizlenir. --}}
@php $row = 0; @endphp
<div class="table-wrap"><table>
    <thead>
        <tr>
            <th class="num" data-col="no">#</th>
            <th data-col="group">Grup</th>
            <th data-col="name">Adı Soyadı</th>
            <th data-col="identity">T.C. / Pasaport</th>
            <th data-col="phone">Telefon</th>
            <th data-col="birth">Doğum t.</th>
            <th class="num" data-col="gender">C.</th>
            <th data-col="pickup">Biniş</th>
            <th data-col="notes">Not</th>
            <th class="sign" data-col="sign">Bindi</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($groups as $group)
            @forelse ($group->passengers as $passenger)
                <tr class="{{ $loop->first ? 'group-start' : '' }}">
                    <td class="num" data-col="no">{{ ++$row }}</td>
                    @if ($loop->first)
                        <td class="group-cell" data-col="group" rowspan="{{ $group->passengers->count() }}">
                            {{ $group->name ?: $group->contact_name }}
                            <small>{{ $group->passenger_count }} kişi</small>
                            <small>{{ $group->contact_phone }}</small>
                            @if ($group->notes)<small>Not: {{ \Illuminate\Support\Str::limit($group->notes, 80) }}</small>@endif
                        </td>
                    @endif
                    <td data-col="name">{{ $passenger->full_name }}</td>
                    <td data-col="identity">{{ $passenger->identity ?: '—' }}</td>
                    <td data-col="phone">{{ $passenger->phone ?: '' }}</td>
                    <td data-col="birth" class="nowrap">{{ $passenger->birth_label }}</td>
                    <td class="num" data-col="gender">{{ $passenger->gender?->short() }}</td>
                    <td data-col="pickup">{{ $passenger->pickup_point ?: $group->pickup_point }}</td>
                    <td data-col="notes"><small class="muted">{{ $passenger->notes }}</small></td>
                    <td class="sign" data-col="sign"></td>
                </tr>
            @empty
                <tr class="group-start">
                    <td class="num" data-col="no">—</td>
                    <td class="group-cell" data-col="group">{{ $group->name ?: $group->contact_name }}</td>
                    <td colspan="8" class="muted">Bu grubun yolcu bilgileri girilmemiş.</td>
                </tr>
            @endforelse
        @empty
            <tr><td colspan="10" class="muted" style="text-align:center; padding: 14px;">Bu araçta yolcu yok.</td></tr>
        @endforelse
    </tbody>
</table></div>
