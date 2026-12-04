<?php
require dirname(__DIR__) . '/app/bootstrap.php';
init_session();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Método no permitido'); }
verify_csrf();
$_SESSION = [];
session_regenerate_id(true);
go('/login.php');
