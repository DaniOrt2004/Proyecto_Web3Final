<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso restringido.');
}

require_once dirname(__DIR__).'/app/bootstrap.php';

$aplicar = in_array('--aplicar', $argv, true);
$pdo = null;

try {
    $pdo = db();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_usuario, correo, rol
        FROM usuarios
        WHERE correo LIKE ?
          AND rol IN ('cliente','abogado')
        FOR UPDATE
    ");

    $stmt->execute(['demo-v1-%@legalconecta.test']);
    $cuentas = $stmt->fetchAll();

    $clientes = 0;
    $abogados = 0;

    foreach ($cuentas as $cuenta) {

        if (!preg_match(
            '/^demo-v1-(cliente|abogado)-[0-9]{2}@legalconecta\.test$/D',
            $cuenta['correo'],
            $coincidencias
        ) || $coincidencias[1] !== $cuenta['rol']) {
            throw new RuntimeException(
                'Se encontro una cuenta con formato inesperado.'
            );
        }

        if ($cuenta['rol'] === 'cliente') {
            $clientes++;
        } else {
            $abogados++;
        }
    }

    echo "Cuentas identificadas: ".count($cuentas).PHP_EOL;
    echo "Clientes: ".$clientes.PHP_EOL;
    echo "Abogados: ".$abogados.PHP_EOL;

    if (count($cuentas) !== 41 ||
        $clientes !== 20 ||
        $abogados !== 21) {

        throw new RuntimeException(
            'La cantidad de cuentas no coincide con la carga original.'
        );
    }

    if (!$aplicar) {

        $pdo->rollBack();

        echo "SIMULACION CORRECTA".PHP_EOL;
        echo "No se modificaron contrasenas.".PHP_EOL;

        exit(0);
    }

    $update = $pdo->prepare("
        UPDATE usuarios
        SET contrasena=?
        WHERE id_usuario=?
          AND correo=?
    ");

    $total = 0;

    foreach ($cuentas as $cuenta) {

        $aleatoria = bin2hex(random_bytes(32));
        $hash = password_hash($aleatoria, PASSWORD_DEFAULT);

        if ($hash === false) {
            throw new RuntimeException(
                'No se pudo generar una contrasena segura.'
            );
        }

        $update->execute([
            $hash,
            (int)$cuenta['id_usuario'],
            $cuenta['correo']
        ]);

        if ($update->rowCount() !== 1) {
            throw new RuntimeException(
                'No se pudo actualizar una cuenta.'
            );
        }

        $total++;
    }

    $pdo->commit();

    echo "Cuentas protegidas: ".$total.PHP_EOL;
    echo "PROTECCION CONFIRMADA".PHP_EOL;

} catch (Throwable $e) {

    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    echo "OPERACION CANCELADA".PHP_EOL;
    exit(1);
}