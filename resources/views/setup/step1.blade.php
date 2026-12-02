<header>
    <h1>{{ __('Setup') }} - {{ __('Step') }} 1</h1>
</header>
<form method="post" action="/setup/step2">
    <div class="form-group">
        <label for="language">{{ __('Choose language') }}:</label>
        <select name="language" id="language" required="required">
            <option value="en" selected="selected">English</option>
            <option value="es" selected="selected">Spanish</option>
        </select>
    </div>
    <div class="form-group">
        <button type="submit" class="btn btn-primary">{{ __('Next') }}</button>
    </div>
</form>
