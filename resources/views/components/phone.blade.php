{{--
    Phone input with its label and validation error. Any other attribute goes to the input.
    Params: name, label, value (old input wins), icon (line-awesome class, e.g. "las la-phone").
    A pasted number is cleaned before the browser can cut it at maxlength.
--}}
@props(['name', 'label', 'value' => null, 'icon' => null])
<label for="{{ $name }}" class="label-control">{{ $label }}</label>
@if($icon)
<div class="input-group has-validation">
    <span class="input-group-text"><i class="{{ $icon }}"></i></span>
@endif
    <input type="tel" name="{{ $name }}" id="{{ $name }}" value="{{ old($name, $value) }}" data-phone
           {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>
    @error($name)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
@if($icon)
</div>
@endif
@once
@push('scripts')
<script>
    /**
     * Inserts the pasted number without spaces, dashes, dots, parentheses or invisible characters.
     * A number still longer than maxlength is kept whole, so the server rejects it instead of
     * saving it cut.
     */
    document.addEventListener('paste', (event) => {
        const input = event.target.closest?.('input[data-phone]');
        const pasted = event.clipboardData?.getData('text') ?? '';
        if (!input || input.readOnly || pasted === '') {
            return;
        }

        event.preventDefault();
        const phone = pasted.replace(/[\s\p{Z}\p{Cf}\p{Pd}\u2212.()]+/gu, '');
        input.setRangeText(phone, input.selectionStart, input.selectionEnd, 'end');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
</script>
@endpush
@endonce
