import http from 'node:http';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { spawn } from 'node:child_process';

function parseEnv(path) {
  let text;
  try { text = readFileSync(path, 'utf8'); } catch { return {}; }
  return Object.fromEntries(text.split(/\r?\n/).flatMap((line) => {
    const match = line.match(/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s*$/);
    if (!match) return [];
    const value = match[2].replace(/\s+#.*$/, '').replace(/^(['"])(.*)\1$/, '$2');
    return [[match[1], value]];
  }));
}

const root = resolve(process.cwd(), '../..');
const rootEnv = parseEnv(resolve(root, '.env'));
const apiEnv = parseEnv(resolve(root, 'apps/api/.env'));
const accounts = [
  { role: 'platform administrator', email: apiEnv.VANORA_SUPER_ADMIN_EMAIL, password: apiEnv.VANORA_SUPER_ADMIN_PASSWORD, mfa: true },
  { role: 'organisation owner', email: rootEnv.VANORA_DEMO_OWNER_EMAIL, password: rootEnv.VANORA_DEMO_OWNER_PASSWORD, mfa: true },
  { role: 'driver', email: rootEnv.VANORA_DEMO_DRIVER_EMAIL || 'driver@manwithavan.test', password: rootEnv.VANORA_DEMO_DRIVER_PASSWORD, mfa: false, path: '/driver/jobs', heading: 'My assigned jobs' },
  { role: 'customer', email: rootEnv.VANORA_DEMO_CUSTOMER_EMAIL, password: rootEnv.VANORA_DEMO_CUSTOMER_PASSWORD, mfa: false, path: '/bookings', heading: 'Your quotations' },
];
for (const account of accounts) {
  if (!account.email || !account.password) throw new Error(`Missing local ${account.role} credentials. Configure their ignored environment file first.`);
}

const proxies = await Promise.all([[3000, 'web', 3000], [8000, 'nginx', 80]].map(([port, hostname, targetPort]) => new Promise((resolvePromise, reject) => {
  const server = http.createServer((request, response) => {
    const upstream = http.request({ hostname, port: targetPort, path: request.url, method: request.method, headers: request.headers }, (result) => {
      response.writeHead(result.statusCode ?? 502, result.headers);
      result.pipe(response);
    });
    upstream.on('error', () => { response.writeHead(502); response.end(); });
    request.pipe(upstream);
  });
  server.once('error', reject);
  server.listen(port, '127.0.0.1', () => resolvePromise(server));
})));

async function waitFor(url) {
  const until = Date.now() + 90_000;
  while (Date.now() < until) {
    try {
      const response = await fetch(url, { signal: AbortSignal.timeout(3_000) });
      if (response.ok) return;
    } catch { /* Wait for cold Next.js and Laravel startup. */ }
    await new Promise((resolvePromise) => setTimeout(resolvePromise, 500));
  }
  throw new Error(`Local demo browser dependency did not become ready: ${url}`);
}

let browserTests;
try {
  await Promise.all([waitFor('http://web:3000/login'), waitFor('http://nginx/api/v1/health')]);
  browserTests = spawn('node', ['e2e/verify-local-demo-accounts.mjs'], { stdio: 'inherit', env: process.env });
  const exitCode = await new Promise((resolvePromise, reject) => {
    browserTests.once('error', reject);
    browserTests.once('exit', (code) => resolvePromise(code ?? 1));
  });
  if (exitCode !== 0) process.exitCode = exitCode;
} finally {
  if (browserTests && browserTests.exitCode === null) browserTests.kill('SIGTERM');
  await Promise.all(proxies.map((server) => new Promise((resolvePromise) => {
    server.closeAllConnections();
    server.close(resolvePromise);
  })));
}
