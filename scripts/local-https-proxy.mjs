import fs from 'node:fs';
import http from 'node:http';
import https from 'node:https';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const projectRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const certificateDirectory = path.join(projectRoot, 'storage', 'app', 'private', 'local-https');
const keyPath = path.join(certificateDirectory, 'server.key');
const certificatePath = path.join(certificateDirectory, 'server.crt');
const listenHost = process.env.LOCAL_HTTPS_HOST || '192.168.1.11';
const listenPort = Number(process.env.LOCAL_HTTPS_PORT || 8443);
const laravelHost = process.env.LOCAL_LARAVEL_HOST || '127.0.0.1';
const laravelPort = Number(process.env.LOCAL_LARAVEL_PORT || 8010);

if (!fs.existsSync(keyPath) || !fs.existsSync(certificatePath)) {
    console.error('Faltan los certificados. Ejecuta: php scripts/create-local-https-cert.php <IP-LAN-DEL-PC>');
    process.exit(1);
}

const server = https.createServer({ key: fs.readFileSync(keyPath), cert: fs.readFileSync(certificatePath) }, (request, response) => {
    const clientIp = request.socket.remoteAddress || '';
    const headers = {
        ...request.headers,
        host: request.headers.host,
        'x-forwarded-for': clientIp,
        'x-forwarded-host': request.headers.host,
        'x-forwarded-port': String(listenPort),
        'x-forwarded-proto': 'https',
    };

    const upstream = http.request({ hostname: laravelHost, port: laravelPort, method: request.method, path: request.url, headers }, upstreamResponse => {
        const outgoingHeaders = { ...upstreamResponse.headers };
        const cookies = outgoingHeaders['set-cookie'];
        if (cookies) {
            outgoingHeaders['set-cookie'] = cookies.map(cookie => /;\s*secure(?:;|$)/i.test(cookie) ? cookie : `${cookie}; Secure`);
        }
        response.writeHead(upstreamResponse.statusCode || 502, outgoingHeaders);
        upstreamResponse.pipe(response);
    });

    upstream.on('error', error => {
        console.error(`No se pudo alcanzar Laravel en ${laravelHost}:${laravelPort}: ${error.message}`);
        if (!response.headersSent) response.writeHead(502, { 'content-type': 'text/plain; charset=utf-8' });
        response.end('LegalConecta no responde en el servidor local.');
    });
    request.pipe(upstream);
});

server.on('error', error => {
    console.error(`No se pudo iniciar HTTPS local: ${error.message}`);
    process.exitCode = 1;
});
server.listen(listenPort, listenHost, () => {
    console.log(`HTTPS local activo en https://${listenHost}:${listenPort} → http://${laravelHost}:${laravelPort}`);
    console.log('Escuchando solo en la IP Wi‑Fi; no es un túnel para Internet.');
});
