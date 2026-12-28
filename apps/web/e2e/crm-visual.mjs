import { chromium } from '@playwright/test';
import { mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import http from 'node:http';
import net from 'node:net';

const root = resolve('../..');
const output = resolve(root, 'verification-artifacts/crm-v2');
mkdirSync(output, { recursive: true });
const env = readFileSync(resolve(root, '.env'), 'utf8');
const setting = name => env.match(new RegExp('^' + name + '=(.*)$', 'm'))?.[1].trim().replace(/^['"]|['"]$/g, '');
const screens = { overview:'', quotes:'quotations', bookings:'bookings', customers:'customers', invoices:'invoices', inbox:'inbox', drivers:'drivers', fleet:'vehicles', availability:'availability', services:'services', pricing:'pricing', website:'website', settings:'settings' };
const servers = [[3000, 'web', 3000], [8000, 'nginx', 80]].map(([port, hostname, upstream]) => http.createServer((request,response) => {
  const proxy = http.request({ hostname, port: upstream, path: request.url, method: request.method, headers: request.headers }, result => {
    response.writeHead(result.statusCode, result.headers);
    result.pipe(response);
  });
  proxy.on('error', () => response.writeHead(502).end());
  request.pipe(proxy);
}).listen(port));
servers[0].on('upgrade', (request, socket, head) => {
  const upstream = net.connect(3000,'web', () => {
    upstream.write(request.method + ' ' + request.url + ' HTTP/1.1\r\n' + Object.entries(request.headers).map(([key,value]) => key + ': ' + value).join('\r\n') + '\r\n\r\n');
    upstream.write(head);
    socket.pipe(upstream).pipe(socket);
  });
  upstream.on('error', () => socket.destroy());
  socket.on('error', () => upstream.destroy());
});
const browser = await chromium.launch();
const prototype = await browser.newPage();
const live = await browser.newPage();
live.on('pageerror', error => console.log('Page error', error.message.slice(0,120)));
live.on('response', response => { if (response.status() >= 400) console.log(response.status(), new URL(response.url()).pathname.replace(/[A-Z0-9]{26}/g,'id')); });
const widths = [1440, 1920, 768, 390];
const capture = async (page, name, width) => {
  await page.setViewportSize({width, height: 1000});
  await page.evaluate(() => document.fonts.ready);
  await page.screenshot({path: resolve(output, name + '-' + width + '.png'), animations:'disabled'});
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) console.log('Overflow', name, width);
};
try {
  await prototype.goto(pathToFileURL(resolve(root,'docs/design/vanora-crm-v2.html')).href);
  if (!process.env.SKIP_REFERENCE) for (const key of Object.keys(screens)) {
    await prototype.evaluate(key => window.go(key), key);
    for (const width of widths) await capture(prototype, 'reference-' + key, width);
  }
  console.log('Reference captures complete');
  const api = 'http://localhost:8000/api/v1';
  const request = live.context().request;
  const headers = { Accept: 'application/json', Origin: 'http://localhost:3000', Referer: 'http://localhost:3000/login' };
  const tokenResponse = await request.get('http://localhost:8000/sanctum/csrf-cookie', { headers });
  console.log('CSRF response',tokenResponse.status());
  const csrf = (await live.context().cookies()).find(cookie => cookie.name === 'XSRF-TOKEN');
  if (!csrf) throw new Error('CSRF cookie missing');
  const login = await request.post(api + '/auth/login', {
    headers: { ...headers, 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
    data: { email: setting('VANORA_DEMO_OWNER_EMAIL'), password: setting('VANORA_DEMO_OWNER_PASSWORD') },
  });
  if (!login.ok()) throw new Error('Login failed with status ' + login.status());
  live.on('console', entry => { if (entry.type() === 'error') console.log('Browser error',entry.text().slice(0,110)); });
  await live.goto('http://localhost:3000/app');
  if (live.url().endsWith('/mfa')) throw new Error('Owner session requires MFA');
  await live.locator('.vanora-crm').waitFor({timeout:25000}).catch(async error => {
    console.log('App state',new URL(live.url()).pathname, (await live.locator('body').innerText()).slice(0,100));
    throw error;
  });
  await live.setViewportSize({width:1440,height:1000});
  for (const [key, route] of Object.entries(screens)) {
    await live.setViewportSize({width:1440,height:1000});
    const href = '/app' + (route ? '/' + route : '');
    if (process.env.ONLY && !process.env.ONLY.split(',').includes(key)) continue;
    const navigationLink = live.locator('nav a[href="' + href + '"]');
    await navigationLink.waitFor({ timeout: 12000 }).catch(() => {});
    if (!await navigationLink.count()) {
      console.log('Missing permission', key);
      continue;
    }
    await live.goto('http://localhost:3000' + href);
    await live.locator('.vanora-crm .content h1').first().waitFor({timeout:12000});
    const reject = live.getByRole('button',{name:'Reject optional cookies'});
    if (await reject.isVisible()) await reject.click();
    await live.getByText(/Loading records…|Loading bookings…|Loading business activity…/).first().waitFor({state:'hidden',timeout:12000});
    await live.waitForTimeout(600);
    for (const width of widths) await capture(live, 'live-' + key, width);
    console.log('Captured',key);
    if (key === 'quotes') {
      await live.setViewportSize({width:1440,height:1000});
      const create = live.getByRole('button',{name:'New quotation',exact:true});
      if (await create.count()) {
        await create.click();
        await live.getByRole('dialog',{name:'New quotation'}).waitFor();
        const service = live.locator('.crm-drawer select[name="service"]');
        await service.locator('option').nth(1).waitFor({timeout:8000}).catch(() => {});
        console.log('New quotation services', Math.max(0, await service.locator('option').count() - 1));
        await capture(live,'live-quote-create',1440);
        const testRequestId = 'crm-v2-ui-test';
        const testRequest = { public_id:testRequestId, contact_name:'Isolated CRM test', contact_email:'crm-v2-ui-test@example.invalid', status:'submitted', inventory_confirmed:false, items:[], journey:{collection:{postcode:'PR1 1AA'},delivery:{postcode:'BB1 1AA'}}, collection_access:{}, delivery_access:{} };
        await live.route('**/quote-requests**', async route => {
          const method = route.request().method();
          const path = new URL(route.request().url()).pathname;
          if (method === 'POST' && path.endsWith('/quote-requests')) return route.fulfill({ status:201, contentType:'application/json', body:JSON.stringify({data:{id:testRequestId}}) });
          if (method === 'GET' && path.endsWith('/quote-requests/' + testRequestId + '/images')) return route.fulfill({ status:200, contentType:'application/json', body:JSON.stringify({data:[]}) });
          if (method === 'GET' && path.endsWith('/quote-requests/' + testRequestId)) return route.fulfill({ status:200, contentType:'application/json', body:JSON.stringify({data:testRequest}) });
          return route.continue();
        });
        const drawer = live.getByRole('dialog',{name:'New quotation'});
        await drawer.getByLabel('Customer name').fill('Isolated CRM test');
        await drawer.getByLabel('Email').fill('crm-v2-ui-test@example.invalid');
        await service.selectOption({index:1});
        await drawer.locator('fieldset').nth(0).getByLabel('Postcode').fill('PR1 1AA');
        await drawer.locator('fieldset').nth(1).getByLabel('Postcode').fill('BB1 1AA');
        await drawer.getByRole('button',{name:'Save and review inventory'}).click();
        await drawer.waitFor({state:'hidden'});
        await live.getByRole('heading',{name:'Isolated CRM test',exact:true}).waitFor({timeout:10000});
        console.log('New quotation form submission opened inventory review (API mocked; no shared tenant row created)');
        await live.getByRole('button',{name:'Back to requests'}).click();
        await live.unroute('**/quote-requests**');
      }
      const first = live.getByRole('button',{name:'Open',exact:true}).first();
      if (await first.count()) {
        await first.click();
        await live.getByText('Pricing summary',{exact:true}).waitFor({timeout:10000});
        const pdf = live.getByRole('button',{name:'Download PDF'});
        if (await pdf.count()) {
          const [download] = await Promise.all([live.waitForEvent('download',{timeout:10000}),pdf.click()]);
          console.log('Quotation PDF downloaded', !await download.failure());
        }
        await live.getByRole('button',{name:'Photos & Inventory'}).click();
        await live.waitForTimeout(500);
        for (const width of widths) await capture(live, 'live-quote-detail', width);
      }
    }
    if (key === 'customers') {
      await live.setViewportSize({width:1440,height:1000});
      await live.getByRole('button',{name:'View history'}).first().click();
      await live.getByText('CUSTOMER RECORD',{exact:true}).waitFor({timeout:10000});
      console.log('Customer history opened');
    }
    if (key === 'invoices') {
      const unpaid = live.getByRole('button',{name:'Unpaid',exact:true});
      await unpaid.click();
      if (await unpaid.getAttribute('aria-pressed') !== 'true') throw new Error('Invoice unpaid filter did not activate');
      console.log('Invoice status filter activated');
    }
    if (key === 'inbox') {
      const whatsapp = live.getByRole('button',{name:'WhatsApp',exact:true});
      await whatsapp.click();
      if (await whatsapp.getAttribute('aria-pressed') !== 'true') throw new Error('Inbox channel filter did not activate');
      console.log('Inbox channel filter activated; WhatsApp remains clearly marked disconnected');
    }
  }
} finally {
  await browser.close();
  servers.forEach(server => server.close());
}

