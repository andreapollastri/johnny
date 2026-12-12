{{-- The events a channel (or the bell) wants, by category. --}}
<div class="event-groups">
    @foreach ($events as $category => $list)
        <fieldset class="event-group">
            <legend>{{ $category }}</legend>
            @foreach ($list as $key => $label)
                <label class="checkbox-inline"><input type="checkbox" name="events[]" value="{{ $key }}" @checked(in_array($key, (array) $chosen, true))> {{ $label }}</label>
            @endforeach
        </fieldset>
    @endforeach
</div>
@error('events') <p class="field-error">{{ $message }}</p> @enderror
