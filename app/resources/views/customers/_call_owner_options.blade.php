@if ($customer->owner_id && ! $appointers->contains('id', $customer->owner_id))
    <option value="{{ $customer->owner_id }}" disabled @selected(filled($selectedId) && ! $appointers->contains('id', $selectedId))>{{ $customer->owner?->name }}（現在の担当・選択対象外）</option>
@endif
<option value="" @selected(blank($selectedId))>未担当</option>
@foreach ($appointers as $appointer)
    <option value="{{ $appointer->id }}" @selected((string) $selectedId === (string) $appointer->id)>{{ $appointer->name }}</option>
@endforeach
