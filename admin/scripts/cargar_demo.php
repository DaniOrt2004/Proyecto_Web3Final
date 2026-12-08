<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
$apply = in_array('--aplicar', $argv, true);
$pdo = null; $locked = false;
try {
    echo "[1/6] Conectando con Aiven...\n"; $pdo = db();
    $locked = (int)$pdo->query("SELECT GET_LOCK('legalconecta_demo_v1', 10)")->fetchColumn() === 1;
    if (!$locked) throw new RuntimeException('No se obtuvo el bloqueo de carga.');
    echo "[2/6] Iniciando transaccion...\n"; $pdo->beginTransaction();
    $run = function(string $sql, array $params = []) use ($pdo): PDOStatement {
        $s = $pdo->prepare($sql); $s->execute($params); return $s;
    };
    $names = ['Derecho Penal','Derecho Civil','Derecho Familiar','Derecho Laboral','Derecho Comercial','Derecho Administrativo'];
    $topics = ['Orientación penal','Revisión de contratos civiles','Orientación familiar','Consulta laboral','Asesoría comercial','Orientación administrativa'];
    $spec = [];
    foreach ($names as $name) {
        $id = $run("SELECT id_especialidad FROM especialidades WHERE nombre=? AND estado='activo'", [$name])->fetchColumn();
        if (!$id) throw new RuntimeException('Falta especialidad activa: '.$name);
        $spec[] = (int)$id;
    }
    $prefix = 'demo-v1-';
    if ((int)$run('SELECT COUNT(*) FROM usuarios WHERE correo LIKE ?', [$prefix.'%@legalconecta.test'])->fetchColumn() > 0) {
        throw new RuntimeException('Ya existen cuentas de este lote. No se insertara nada para evitar duplicados.');
    }
    $first = ['Valeria','Mateo','Camila','Diego','Lucía','Gabriel','Sofía','Andrés','Elena','Nicolás','Mariana','Javier','Paula','Daniel','Carolina','Adrián','Isabel','Marco','Natalia','Sebastián','Andrea'];
    $last = ['Rojas','Vargas','Mendoza','Flores','Salazar','Quispe','Rivera','Aguilar','Paredes','Cruz','Molina','Suárez','Vega','Arias','Torres','Castro','Ríos','Medina','López','Soto','Chávez'];
    $cities = ['Cochabamba','La Paz','Santa Cruz','Sucre','Tarija','Oruro','Potosí','Trinidad','Cobija'];
    $password = bin2hex(random_bytes(16));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!$hash) throw new RuntimeException('No se pudo generar el hash.');
    $user = function(string $name,string $surname,string $role,int $i) use ($run,$pdo,$hash,$prefix): int {
        $run('INSERT INTO usuarios (nombre,apellido,correo,contrasena,rol,estado) VALUES (?,?,?,?,?,?)', [$name,$surname,$prefix.$role.'-'.sprintf('%02d',$i).'@legalconecta.test',$hash,$role,'activo']);
        return (int)$pdo->lastInsertId();
    };
    $clients = []; $services = [];
    echo "[3/6] Generando clientes...\n"; for ($i=1;$i<=20;$i++) {
        $uid=$user($first[($i+5)%21],$last[($i+9)%21],'cliente',$i);
        $run('INSERT INTO clientes (id_usuario,direccion) VALUES (?,?)',[$uid,$cities[($i-1)%9].' (demo)']);
        $clients[]=(int)$pdo->lastInsertId();
    }
    echo "[4/6] Generando abogados y servicios...\n"; for ($i=1;$i<=21;$i++) {
        $uid=$user($first[$i-1],$last[$i-1],'abogado',$i);
        $status=$i<=15?'aprobado':($i<=19?'pendiente':'rechazado');
        $a=($i-1)%6; $b=($a+1+($i%4))%6;
        $run('INSERT INTO abogados (id_usuario,numero_matricula,descripcion,experiencia_anios,ciudad,estado_aprobacion,fecha_aprobacion) VALUES (?,?,?,?,?,?,?)',[$uid,'DEMO-V1-'.sprintf('%02d',$i),'Perfil ficticio de demostración. Áreas: '.$names[$a].' y '.$names[$b].'. No ofrece asesoría real.',2+($i*3)%17,$cities[($i-1)%9],$status,$status==='aprobado'?date('Y-m-d H:i:s'):null]);
        $aid=(int)$pdo->lastInsertId();
        foreach ([$a,$b] as $k) $run('INSERT INTO abogado_especialidad (id_abogado,id_especialidad) VALUES (?,?)',[$aid,$spec[$k]]);
        if ($status!=='aprobado') continue;
        for ($j=0;$j<($i<=5?3:2);$j++) {
            $k=$j===1?$b:$a;
            $title=$topics[$k].($j===2?' - revisión documental':'');
            $run('INSERT INTO servicios (id_abogado,titulo,descripcion,precio_referencial,estado) VALUES (?,?,?,?,?)',[$aid,$title,'Servicio ficticio para demostración académica. Consulta y revisión inicial de '.$names[$k].'.',100+25*(($i+$j*3)%13),'activo']);
            $services[]=(int)$pdo->lastInsertId();
        }
    }
    echo "[5/6] Generando solicitudes y resenas...\n"; for ($i=0;$i<40;$i++) {
        $status=$i<25?'finalizada':($i<31?'pendiente':($i<36?'aceptada':'rechazada'));
        $run('INSERT INTO solicitudes (id_cliente,id_servicio,mensaje,estado,fecha_solicitud) VALUES (?,?,?,?,?)',[$clients[$i%20],$services[$i%35],'Solicitud ficticia de demostración.',$status,date('Y-m-d H:i:s',time()-(45-$i)*86400)]);
        $sid=(int)$pdo->lastInsertId();
        if ($i<25) {
            $rating=[5,4,5,3,4,5,2,4][$i%8];
            $run('INSERT INTO resenas (id_solicitud,calificacion,comentario,fecha_resena) VALUES (?,?,?,?)',[$sid,$rating,'Reseña ficticia de demostración.',date('Y-m-d H:i:s',time()-(44-$i)*86400)]);
        }
    }
    echo "[6/6] Finalizando proceso...\n"; if ($apply) { $pdo->commit(); echo "CARGA CONFIRMADA\n"; }
    else { $pdo->rollBack(); echo "SIMULACION CORRECTA: registros revertidos.\n"; }
    echo "Usuarios: 41 | Clientes: 20 | Abogados: 21 | Especialidades vinculadas: 42\nServicios: 35 | Solicitudes: 40 | Resenas: 25\n";
    if ($apply) echo "Contrasena temporal del lote (guardar en privado): $password\n";
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Carga cancelada: '.$e->getMessage().PHP_EOL); exit(1);
} finally {
    if ($pdo && $locked) $pdo->query("SELECT RELEASE_LOCK('legalconecta_demo_v1')");
}
