<?php

declare(strict_types=1);

$ip = $argv[1] ?? getenv('LOCAL_HTTPS_IP') ?: '192.168.1.11';
if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
    fwrite(STDERR, "Uso: php scripts/create-local-https-cert.php <IP-LAN-DEL-PC>\n");
    exit(2);
}

$directory = dirname(__DIR__).'/storage/app/private/local-https';
if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
    throw new RuntimeException('No se pudo crear el directorio privado para los certificados.');
}
foreach (['ca.crt', 'server.crt', 'server.key'] as $file) {
    if (is_file($directory.'/'.$file)) {
        fwrite(STDERR, "Ya existen certificados locales en {$directory}. No se sobrescribieron.\n");
        exit(1);
    }
}

$configPath = $directory.'/openssl.cnf';
$config = <<<CONF
[req]
default_bits = 2048
prompt = no
distinguished_name = dn
req_extensions = server_req

[dn]
CN = LegalConecta local

[ca_dn]
CN = LegalConecta local CA

[v3_ca]
basicConstraints = critical,CA:TRUE,pathlen:0
keyUsage = critical,keyCertSign,cRLSign,digitalSignature
subjectKeyIdentifier = hash

[server_req]
subjectAltName = @alt_names

[server_cert]
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = @alt_names
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid,issuer

[alt_names]
DNS.1 = localhost
IP.1 = 127.0.0.1
IP.2 = {$ip}
CONF;
file_put_contents($configPath, $config);

$options = ['config' => $configPath, 'digest_alg' => 'sha256'];
$keyOptions = $options + ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
$caKey = openssl_pkey_new($keyOptions);
if (! $caKey) throw new RuntimeException('OpenSSL no pudo crear la llave CA: '.openssl_error_string());
$caRequest = openssl_csr_new(['commonName' => 'LegalConecta local CA'], $caKey, $options);
if (! $caRequest) throw new RuntimeException('OpenSSL no pudo crear la solicitud CA: '.openssl_error_string());
$caCertificate = openssl_csr_sign($caRequest, null, $caKey, 365, $options + ['x509_extensions' => 'v3_ca'], 1);
if (! $caCertificate) throw new RuntimeException('OpenSSL no pudo firmar la CA: '.openssl_error_string());
$serverKey = openssl_pkey_new($keyOptions);
if (! $serverKey) throw new RuntimeException('OpenSSL no pudo crear la llave del servidor: '.openssl_error_string());
$serverRequest = openssl_csr_new(['commonName' => 'LegalConecta local'], $serverKey, $options + ['req_extensions' => 'server_req']);
if (! $serverRequest) throw new RuntimeException('OpenSSL no pudo crear la solicitud del servidor: '.openssl_error_string());
$serverCertificate = openssl_csr_sign($serverRequest, $caCertificate, $caKey, 365, $options + ['x509_extensions' => 'server_cert'], 2);
if (! $serverCertificate) throw new RuntimeException('OpenSSL no pudo firmar el servidor: '.openssl_error_string());

if (! openssl_pkey_export($serverKey, $serverPrivateKey, null, ['config' => $configPath])) throw new RuntimeException('OpenSSL no pudo exportar la llave del servidor: '.openssl_error_string());
openssl_x509_export($caCertificate, $caPem);
openssl_x509_export($serverCertificate, $serverPem);

file_put_contents($directory.'/ca.crt', $caPem, LOCK_EX);
file_put_contents($directory.'/server.crt', $serverPem, LOCK_EX);
file_put_contents($directory.'/server.key', $serverPrivateKey, LOCK_EX);
@unlink($configPath);

fwrite(STDOUT, "Certificado HTTPS local creado para https://{$ip}:8443\n");
fwrite(STDOUT, "Certificado CA para instalar manualmente en los dispositivos: {$directory}/ca.crt\n");
fwrite(STDOUT, "La clave privada de la CA no se guarda. La clave del servidor queda solo en el directorio privado local.\n");
