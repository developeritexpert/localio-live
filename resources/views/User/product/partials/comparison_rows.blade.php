@foreach($features as $feature)
<tr class="comp-feat-row">
    <td>{{ $feature->name }}</td>
    @foreach($businesses as $business)
        @php $cell = $values[$business->id][$feature->id] ?? false; @endphp
        <td class="text-center">
            @if(is_string($cell) && !in_array(strtolower(trim($cell)), ['yes','no','true','false','1','0'], true))
                <span style="font-weight: 500; color: #334155;">{{ $cell }}</span>
            @else
                <span class="comp-status {{ $cell !== false ? 'yes' : 'no' }}"><i class="fas fa-{{ $cell !== false ? 'check' : 'times' }}"></i></span>
            @endif
        </td>
    @endforeach
</tr>
@endforeach
