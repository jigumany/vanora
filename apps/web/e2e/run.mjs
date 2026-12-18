import http from 'node:http';
import { spawn } from 'node:child_process';

if (process.env.E2E_TARGET_DATABASE !== 'vanora_e2e') {
  throw new Error('Browser tests require compose.e2e.yaml.');
}
// Preserve real localhost origins/cookie behavior while forwarding transport.
const servers = await Promise.all([[3000, 'web', 3000], [8000, 'nginx', 80]].map(
  ([port, hostname, targetPort]) => new Promise((resolve) => {
    const server = http.createServer((request, response) => {
      const upstream = http.request({ hostname, port: targetPort, path: request.url,
        method: request.method, headers: request.headers }, (result) => {
        response.writeHead(result.statusCode, result.headers);
        result.pipe(response);
      });
      upstream.on('error', () => { response.writeHead(502); response.end(); });
      request.pipe(upstream);
    });
    server.listen(port, '127.0.0.1', () => resolve(server));
  }),
));
async function waitFor(url) {
  const deadline = Date.now() + 90_000;
  while (Date.now() < deadline) {
    try {
      const response = await fetch(url, { signal: AbortSignal.timeout(2_000) });
      if (response.ok) return;
    } catch { /* The API and web containers can take longer to warm after recreation. */ }
    await new Promise((resolve) => setTimeout(resolve, 500));
  }
  throw new Error(`Acceptance dependency did not become ready: ${url}`);
}
await Promise.all([waitFor('http://nginx/up'), waitFor('http://web:3000/register')]);
const testCommand = ['node_modules/@playwright/test/cli.js', 'test'];
if (process.env.E2E_TEST_FILE) testCommand.push(process.env.E2E_TEST_FILE);
const child = spawn('node', testCommand, { stdio: 'inherit' });
child.on('exit', (code) => { servers.forEach((server) => server.close()); process.exitCode = code ?? 1; });
