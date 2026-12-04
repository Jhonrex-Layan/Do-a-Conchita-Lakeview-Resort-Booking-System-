<?php
require dirname(__DIR__) . '/app/bootstrap.php';
if ($uid = Auth::id()) Log::add($uid, 'logout', 'user', $uid, 'Signed out');
Auth::logout();
flash('ok', 'You have signed out.');
redirect('admin/login.php');
