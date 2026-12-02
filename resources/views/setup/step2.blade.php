<header>
    <h1>{{ __('Setup') }} - {{ __('Step') }} 2</h1>
</header>
<form method="post" action="/setup/step3">
    <div class="form-group">
        <label for="db_host">Host</label>
        <input type="text" name="db_host" id="db_host" value="127.0.0.1" class="form-control" required="required">
    </div>

    <div class="form-group">
        <label for="db_port">{{ __('Port') }}</label>
        <input type="text" name="db_port" id="db_port" value="3306" class="form-control" required="required">
    </div>

    <div class="form-group">
        <label for="db_database">Database</label>
        <input type="text" name="db_database" id="db_database" value="" class="form-control" required="required">
    </div>

    <div class="form-group">
        <label for="db_username">{{ __('Username') }}</label>
        <input type="text" name="db_username" id="db_username" value="" class="form-control" required="required">
    </div>

    <div class="form-group">
        <label for="db_password">{{ __('Password') }}</label>
        <input type="password" name="db_password" id="db_password" value="" class="form-control" required="required">
    </div>

    <div class="form-group">
        <button type="submit" class="btn btn-primary">{{ __('Next') }}</button>
    </div>
</form>
