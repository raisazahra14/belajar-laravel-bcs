import { spawn, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const rootDir = resolve(__dirname, '../..');
const sqlitePath = resolve(rootDir, 'storage/framework/testing/playwright-e2e.sqlite');
const port = Number(process.env.E2E_PORT || 8010);
const baseUrl = `http://127.0.0.1:${port}`;
const viteCli = resolve(rootDir, 'node_modules/vite/bin/vite.js');
const playwrightCli = resolve(rootDir, 'node_modules/@playwright/test/cli.js');

const sharedEnv = {
  ...process.env,
  APP_ENV: 'local',
  APP_DEBUG: 'false',
  APP_AUTO_LOGIN: 'false',
  APP_URL: baseUrl,
  PHP_CLI_SERVER_WORKERS: '1',
  BCRYPT_ROUNDS: '4',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: sqlitePath,
  CACHE_STORE: 'file',
  SESSION_DRIVER: 'file',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'array',
  PYTHON_EXECUTABLE: process.env.PYTHON_EXECUTABLE || 'python',
  E2E_BASE_URL: baseUrl,
};

function runSync(command, args, label) {
  const result = spawnSync(command, args, {
    cwd: rootDir,
    env: sharedEnv,
    stdio: 'inherit',
  });
  if (result.status !== 0) {
    throw new Error(`${label} gagal dengan kode keluar ${result.status}`);
  }
}

async function waitForServer(url, timeoutMs = 30_000) {
  const started = Date.now();
  while (Date.now() - started < timeoutMs) {
    try {
      const response = await fetch(`${url}/api/v1/status`);
      if (response.ok) return;
    } catch {
      // Server belum siap
    }
    await new Promise((r) => setTimeout(r, 300));
  }
  throw new Error(`Server Laravel E2E tidak merespons di ${url} dalam ${timeoutMs} ms`);
}

let serverProcess = null;

function cleanup() {
  if (serverProcess && !serverProcess.killed) {
    serverProcess.stderr?.destroy();
    if (process.platform === 'win32' && serverProcess.pid) {
      spawnSync('taskkill', ['/PID', String(serverProcess.pid), '/T', '/F'], { stdio: 'ignore' });
    } else {
      serverProcess.kill('SIGTERM');
    }
  }
  if (existsSync(sqlitePath)) {
    try {
      rmSync(sqlitePath, { force: true });
    } catch {
      // Abaikan jika file masih terkunci sesaat
    }
  }
  for (const cmd of ['config:clear', 'route:clear', 'view:clear']) {
    runSync('php', ['artisan', cmd, '--no-interaction'], `Clear ${cmd} pasca E2E`);
  }
}

try {
  mkdirSync(dirname(sqlitePath), { recursive: true });
  writeFileSync(sqlitePath, '');

  if (!existsSync(resolve(rootDir, 'public/build/manifest.json'))) {
    runSync(process.execPath, [viteCli, 'build'], 'Build aset Vite');
  }

  for (const cmd of ['config:clear', 'route:clear', 'view:clear']) {
    runSync('php', ['artisan', cmd, '--no-interaction'], `Clear ${cmd} sebelum E2E`);
  }
  runSync('php', ['artisan', 'migrate:fresh', '--force', '--no-interaction'], 'Migrasi database E2E');
  runSync('php', ['scripts/e2e/seed-e2e.php'], 'Seeding fixture E2E');

  serverProcess = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`], {
    cwd: rootDir,
    env: sharedEnv,
    stdio: ['ignore', 'ignore', 'pipe'],
  });

  serverProcess.stderr?.on('data', (chunk) => {
    const text = chunk.toString();
    if (text.toLowerCase().includes('fatal') || text.toLowerCase().includes('error')) {
      process.stderr.write(`[laravel-e2e] ${text}`);
    }
  });

  await waitForServer(baseUrl);

  const pwResult = spawnSync(process.execPath, [playwrightCli, 'test', ...process.argv.slice(2)], {
    cwd: rootDir,
    env: sharedEnv,
    stdio: 'inherit',
  });

  process.exitCode = pwResult.status ?? 1;
} finally {
  cleanup();
}
