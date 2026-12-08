<?php
require_once dirname(__DIR__) . '/shared/auth.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
render_menu_publico(usuario_actual());
