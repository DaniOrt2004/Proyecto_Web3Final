<?php
require dirname(__DIR__) . '/app/bootstrap.php';
init_session();
go(current_admin() ? '/dashboard.php' : '/login.php');
