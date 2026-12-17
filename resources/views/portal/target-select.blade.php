<select name="target_agent_id" aria-label="Агент друку" class="rounded-md border-gray-300 text-sm">
    <option value="" @selected($target === null)>Спільна черга</option>
    @foreach ($agents as $agent)
        <option value="{{ $agent->id }}" @selected((int) $target === $agent->id)>
            {{ $agent->name }} · #{{ $agent->id }} ({{ $agent->connectionStatus() }})
        </option>
    @endforeach
</select>
