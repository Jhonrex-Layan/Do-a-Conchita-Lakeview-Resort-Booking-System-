<?php
require __DIR__ . '/app/bootstrap.php';
if (Account::user()) {
    Account::logout();
    flash('ok', 'You have signed out.');
}
redirect('index.php');
