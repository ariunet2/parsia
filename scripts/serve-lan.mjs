import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { request } from 'node:http';
import { createServer } from 'node:https';
import { networkInterfaces } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const [address, portOption = '8443'] = process.argv.slice(2);
const port = Number(portOption);
const privateAddress = /^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/;
const interfaces = Object.values(networkInterfaces()).flat();

if (!address || !privateAddress.test(address)
    || !interfaces.some((entry) => entry.family === 'IPv4' && entry.address === address)
    || !Number.isInteger(port) || port < 1024 || port > 65535 || [9081, 9082].includes(port)) {
    throw new Error('Usage: node scripts/serve-lan.mjs <private interface IPv4> [port]');
}

const host = `${address}:${port}`;
const origin = `https://${host}`;
const directory = join(process.env.LOCALAPPDATA, 'ParsiaPro', 'network');
const credentials = JSON.parse(readFileSync(join(directory, 'application-db.json'), 'utf8'));
const root = fileURLToPath(new URL('../', import.meta.url));
const options = {
    key: readFileSync(join(directory, 'web.key')),
    cert: readFileSync(join(directory, 'web.crt')),
    minVersion: 'TLSv1.2',
    requestTimeout: 30_000,
};
const env = {
    ...process.env,
    APP_ENV: 'production',
    APP_DEBUG: 'false',
    APP_URL: origin,
    DB_CONNECTION: 'pgsql',
    DB_URL: '',
    DB_HOST: '127.0.0.1',
    DB_DATABASE: credentials.database,
    DB_PORT: String(credentials.port),
    DB_USERNAME: credentials.username,
    DB_PASSWORD: credentials.password,
    DB_SSLMODE: 'verify-full',
    PGSSLROOTCERT: join(directory, 'ca.crt'),
    SESSION_DRIVER: 'database',
    SESSION_SECURE_COOKIE: 'true',
    PARSIA_LAN_PROXY: '1',
};
delete env.PHP_CLI_SERVER_WORKERS;

const ports = [9081, 9082];
const workers = [];
const hopHeaders = [
    'connection', 'keep-alive', 'proxy-authenticate', 'proxy-authorization',
    'proxy-connection', 'te', 'trailer', 'transfer-encoding', 'upgrade',
];

function endToEndHeaders(headers) {
    const exclusions = new Set([...hopHeaders, ...(headers.connection ?? '').toLowerCase().split(/\s*,\s*/)]);
    return Object.fromEntries(Object.entries(headers).filter(([name]) => !exclusions.has(name)));
}

let nextWorker = 0;
const server = createServer(options, (incoming, outgoing) => {
    if (incoming.headers.host !== host || !incoming.url?.startsWith('/') || incoming.url.startsWith('//')) {
        outgoing.writeHead(400).end();
        return;
    }

    if (incoming.url === '/') {
        outgoing.writeHead(302, { location: '/crm/dashboard' }).end();
        return;
    }

    const headers = endToEndHeaders(incoming.headers);
    for (const name of Object.keys(headers)) {
        if (name === 'forwarded' || name.startsWith('x-forwarded-')) delete headers[name];
    }
    const upstream = request({
        hostname: '127.0.0.1',
        port: ports[nextWorker],
        path: incoming.url,
        method: incoming.method,
        headers: {
            ...headers,
            host,
            'x-forwarded-for': incoming.socket.remoteAddress,
            'x-forwarded-proto': 'https',
        },
        timeout: 30_000,
    }, (response) => {
        outgoing.writeHead(response.statusCode, endToEndHeaders(response.headers));
        response.on('error', () => outgoing.destroy());
        response.pipe(outgoing);
    });
    nextWorker = (nextWorker + 1) % ports.length;

    upstream.on('timeout', () => upstream.destroy());
    upstream.on('error', () => {
        if (outgoing.headersSent) outgoing.destroy();
        else outgoing.writeHead(502).end('Application unavailable');
    });
    outgoing.on('close', () => {
        if (!outgoing.writableFinished) upstream.destroy();
    });
    incoming.pipe(upstream);
});

function stop() {
    server.close();
    for (const worker of workers) worker.kill();
}

const scheduler = spawn('php', ['artisan', 'schedule:work'], {
    cwd: root, env, stdio: 'ignore', windowsHide: true,
});
workers.push(scheduler);
scheduler.once('error', (error) => console.error(`Scheduler: ${error.message}`));
scheduler.once('exit', () => {
    if (server.listening) console.error('Laravel scheduler stopped');
});

server.once('error', (error) => {
    console.error(error.message);
    process.exitCode = 1;
    stop();
});
for (const backendPort of ports) {
    const worker = spawn('php', ['-S', `127.0.0.1:${backendPort}`, '-t', 'public'], {
        cwd: root, env, stdio: 'ignore', windowsHide: true,
    });
    workers.push(worker);
    worker.once('error', (error) => {
        console.error(error.message);
        process.exitCode = 1;
        stop();
    });
    worker.once('exit', () => {
        if (server.listening) {
            console.error(`Loopback PHP worker stopped on port ${backendPort}`);
            process.exitCode = 1;
            stop();
        }
    });
}

process.once('SIGINT', stop);
process.once('SIGTERM', stop);
server.listen(port, address, () => console.log(`Parsia Pro: ${origin}/crm/dashboard`));
