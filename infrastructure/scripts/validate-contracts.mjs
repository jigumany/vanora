import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const webRequire = createRequire(path.join(root, 'apps/web/package.json'));
const eslintRequire = createRequire(webRequire.resolve('eslint/package.json'));
const yaml = eslintRequire('js-yaml');
const readYaml = (name) => yaml.load(fs.readFileSync(path.join(root, name), 'utf8'));
const document = readYaml('docs/api/openapi.yaml');
assert.match(document.openapi, /^3\.1\./);
const methods = ['get', 'post', 'put', 'patch', 'delete', 'options', 'head'];
const operations = new Set();
for (const [uri, item] of Object.entries(document.paths)) {
  for (const method of methods) {
    if (!item[method]) continue;
    assert.ok(item[method].responses, `${method} ${uri} has no responses`);
    operations.add(`${method.toUpperCase()} api/v1${uri}`);
  }
}
function checkRefs(value) {
  if (!value || typeof value !== 'object') return;
  if (value.$ref?.startsWith('#/')) {
    const resolved = value.$ref.slice(2).split('/').reduce((node, key) => node?.[key.replaceAll('~1', '/').replaceAll('~0', '~')], document);
    assert.ok(resolved, `Unresolved reference ${value.$ref}`);
  }
  Object.values(value).forEach(checkRefs);
}
checkRefs(document);
if (process.argv[2]) {
  const routes = JSON.parse(fs.readFileSync(process.argv[2], 'utf8').replace(/^\uFEFF/, ''));
  const actual = new Set(routes.filter((route) => route.uri.startsWith('api/v1/')).flatMap((route) => route.method.split('|').filter((method) => method !== 'HEAD').map((method) => `${method} ${route.uri}`)));
  assert.deepEqual([...operations].sort(), [...actual].sort(), 'OpenAPI and Laravel operations differ');
}
console.log(`OpenAPI 3.1: ${operations.size} operations, local references valid${process.argv[2] ? ', Laravel route parity passed' : ''}.`);
for (const name of fs.readdirSync(path.join(root, '.github/workflows')).filter((name) => /\.ya?ml$/.test(name))) {
  const workflow = readYaml(`.github/workflows/${name}`);
  assert.ok(workflow.on && workflow.jobs, `${name}: triggers and jobs required`);
  for (const job of Object.values(workflow.jobs)) {
    assert.ok(job['runs-on']);
    assert.ok(job.steps?.length);
    for (const step of job.steps) assert.ok(step.run || step.uses);
  }
  console.log(`Workflow YAML and required job/step structure valid: ${name}`);
}
console.log('Remote GitHub Actions execution is a separate check and is not claimed.');
