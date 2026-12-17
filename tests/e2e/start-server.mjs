import { execFileSync, spawn } from 'node:child_process';
import path from 'node:path';

execFileSync('php', ['tests/e2e/setup-e2e-db.php'], {
    stdio: 'inherit',
    env: process.env,
});

const port = process.env.E2E_PORT || '18081';
const publicDir = path.resolve(process.cwd(), 'public');
const serverRouter = path.resolve(process.cwd(), 'tests/e2e/router.php');

const server = spawn(
    'php',
    ['-S', `127.0.0.1:${port}`, '-t', publicDir, serverRouter],
    {
        cwd: publicDir,
        stdio: 'inherit',
        env: process.env,
    },
);

const shutdown = (signal) => {
    if (!server.killed) {
        server.kill(signal);
    }
};

process.on('SIGINT', () => shutdown('SIGINT'));
process.on('SIGTERM', () => shutdown('SIGTERM'));

server.on('exit', (code) => {
    process.exit(code ?? 0);
});
