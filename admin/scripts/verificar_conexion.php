<?php
if (PHP_SAPI !== 'cli') exit('Solo terminal');
require dirname(__DIR__) . '/app/bootstrap.php';
try { $s=db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='legalconecta' AND table_type='BASE TABLE'"); echo 'Tablas en legalconecta: '.$s->fetchColumn().PHP_EOL; }
catch(Throwable $e) { echo 'Error al conectar. Revisa config.local.php, SSL, host y credenciales.'.PHP_EOL; error_log($e->getMessage()); exit(1); }
