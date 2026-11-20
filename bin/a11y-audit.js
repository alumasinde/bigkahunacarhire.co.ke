#!/usr/bin/env node
/**
 * Accessibility audit for the public site.
 *
 * Launches headless Chrome, injects axe-core and reports violations for the
 * key pages at desktop and mobile widths.
 *
 *   node bin/a11y-audit.js [baseUrl]
 *
 * Exit code is non-zero when serious or critical violations are found, so it
 * can be used as a release gate. axe-core is cached under the OS temp dir.
 */
'use strict';

const { spawn, execSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const https = require('https');
const http = require('http');

const BASE = process.argv[2] || 'http://127.0.0.1:8000';
const PAGES = ['/', '/fleet', '/book', '/contact', '/faq', '/services/self-drive', '/fleet/toyota-harrier', '/admin/login'];
const VIEWPORTS = [
  { label: 'desktop', width: 1440, height: 900 },
  { label: 'mobile', width: 390, height: 844 },
];
const PORT = 9333;
const AXE_PORT = 9334;

const CHROME_CANDIDATES = [
  process.env.CHROME_PATH,
  'C:/Program Files/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].filter(Boolean);

const chromePath = CHROME_CANDIDATES.find((p) => fs.existsSync(p));
if (!chromePath) {
  console.error('No Chrome/Edge binary found. Set CHROME_PATH.');
  process.exit(2);
}

const axeCache = path.join(os.tmpdir(), 'bk-axe-4.10.2.min.js');
const userDataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'bk-a11y-'));

function downloadAxe() {
  if (fs.existsSync(axeCache) && fs.statSync(axeCache).size > 100000) {
    return Promise.resolve(fs.readFileSync(axeCache, 'utf8'));
  }
  return new Promise((resolve, reject) => {
    https.get('https://cdnjs.cloudflare.com/ajax/libs/axe-core/4.10.2/axe.min.js', (res) => {
      if (res.statusCode !== 200) return reject(new Error('axe download failed: ' + res.statusCode));
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        const body = Buffer.concat(chunks).toString('utf8');
        fs.writeFileSync(axeCache, body);
        resolve(body);
      });
    }).on('error', reject);
  });
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function waitForDevTools() {
  for (let i = 0; i < 80; i++) {
    try {
      const res = await fetch(`http://127.0.0.1:${PORT}/json/version`);
      if (res.ok) return;
    } catch (_) { /* not up yet */ }
    await sleep(150);
  }
  throw new Error('Chrome DevTools endpoint did not start');
}

function cdpClient(wsUrl) {
  const ws = new WebSocket(wsUrl);
  const pending = new Map();
  const listeners = new Map();
  let nextId = 1;

  ws.addEventListener('message', (event) => {
    const msg = JSON.parse(event.data);
    if (msg.id && pending.has(msg.id)) {
      const { resolve, reject } = pending.get(msg.id);
      pending.delete(msg.id);
      msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result);
      return;
    }
    if (msg.method && listeners.has(msg.method)) {
      for (const fn of listeners.get(msg.method)) fn(msg.params);
    }
  });

  const ready = new Promise((resolve, reject) => {
    ws.addEventListener('open', resolve, { once: true });
    ws.addEventListener('error', () => reject(new Error('CDP socket error')), { once: true });
  });

  return {
    ready,
    send(method, params = {}) {
      return new Promise((resolve, reject) => {
        const id = nextId++;
        pending.set(id, { resolve, reject });
        ws.send(JSON.stringify({ id, method, params }));
      });
    },
    once(method) {
      return new Promise((resolve) => {
        const fn = (params) => {
          listeners.get(method).delete(fn);
          resolve(params);
        };
        if (!listeners.has(method)) listeners.set(method, new Set());
        listeners.get(method).add(fn);
      });
    },
    close() { ws.close(); },
  };
}

async function main() {
  const axeSource = await downloadAxe();
  const axeServer = http.createServer((req, res) => {
    res.writeHead(200, { 'Content-Type': 'application/javascript', 'Cache-Control': 'no-store' });
    res.end(axeSource);
  });
  await new Promise((resolve) => axeServer.listen(AXE_PORT, '127.0.0.1', resolve));

  const chrome = spawn(chromePath, [
    '--headless=new',
    `--remote-debugging-port=${PORT}`,
    `--user-data-dir=${userDataDir}`,
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-gpu',
    '--disable-dev-shm-usage',
    '--hide-scrollbars',
    'about:blank',
  ], { stdio: 'ignore' });

  let client;
  let results = [];
  try {
    await waitForDevTools();
    const target = await (await fetch(`http://127.0.0.1:${PORT}/json/new?${encodeURIComponent('about:blank')}`, { method: 'PUT' })).json();
    client = cdpClient(target.webSocketDebuggerUrl);
    await client.ready;
    await client.send('Page.enable');
    await client.send('Runtime.enable');

    for (const viewport of VIEWPORTS) {
      await client.send('Emulation.setDeviceMetricsOverride', {
        width: viewport.width,
        height: viewport.height,
        deviceScaleFactor: 1,
        mobile: viewport.label === 'mobile',
      });

      for (const page of PAGES) {
        const loaded = client.once('Page.loadEventFired');
        await client.send('Page.navigate', { url: BASE + page });
        await Promise.race([loaded, sleep(15000)]);
        await sleep(400);

        const injection = await client.send('Runtime.evaluate', {
          expression: `new Promise(function (resolve, reject) {
            if (typeof axe !== 'undefined') return resolve('ready');
            var s = document.createElement('script');
            s.src = 'http://127.0.0.1:${AXE_PORT}/axe.min.js';
            s.onload = function () { resolve('loaded'); };
            s.onerror = function () { reject(new Error('axe script failed to load')); };
            document.head.appendChild(s);
          })`,
          awaitPromise: true,
          returnByValue: true,
        });
        if (injection.exceptionDetails) {
          throw new Error('axe injection failed on ' + page + ': ' + JSON.stringify(injection.exceptionDetails));
        }

        const evaluation = await client.send('Runtime.evaluate', {
          expression: `axe.run(document, { resultTypes: ['violations'] }).then(function (r) {
            return r.violations.map(function (v) {
              return {
                id: v.id,
                impact: v.impact,
                help: v.help,
                nodes: v.nodes.length,
                samples: v.nodes.slice(0, 3).map(function (n) {
                  return {
                    target: n.target.join(' '),
                    html: (n.html || '').slice(0, 160),
                    failure: (n.failureSummary || '').replace(/\\s+/g, ' '),
                    data: n.any && n.any[0] && n.any[0].data ? n.any[0].data : null,
                  };
                }),
              };
            });
          })`,
          awaitPromise: true,
          returnByValue: true,
        });

        if (evaluation.exceptionDetails) {
          throw new Error('axe failed on ' + page + ': ' + JSON.stringify(evaluation.exceptionDetails));
        }
        results.push({ url: page, viewport: viewport.label, violations: evaluation.result.value });
      }
    }
  } finally {
    if (client) client.close();
    try { execSync(`taskkill /F /T /PID ${chrome.pid}`, { stdio: 'ignore' }); } catch (_) { try { chrome.kill(); } catch (_) {} }
    try { fs.rmSync(userDataDir, { recursive: true, force: true }); } catch (_) {}
    await new Promise((resolve) => axeServer.close(resolve));
  }

  let blocking = 0;
  for (const result of results) {
    if (!result.violations.length) continue;
    console.log(`\n${result.viewport.padEnd(7)} ${result.url}`);
    for (const v of result.violations) {
      if (v.impact === 'serious' || v.impact === 'critical') blocking++;
      console.log(`  [${v.impact}] ${v.id} (${v.nodes}) — ${v.help}`);
      for (const sample of v.samples) {
        let detail = '';
        if (sample.data && sample.data.contrastRatio) {
          detail = ` ratio ${sample.data.contrastRatio} fg ${sample.data.fgColor} bg ${sample.data.bgColor} (${sample.data.fontSize || ''} ${sample.data.fontWeight || ''})`;
        }
        console.log(`      ${sample.target}${detail}`);
        if (sample.failure) console.log(`        ${sample.failure}`);
      }
    }
  }

  const total = results.reduce((sum, r) => sum + r.violations.length, 0);
  console.log(`\nAudited ${PAGES.length} pages × ${VIEWPORTS.length} viewports — ${total} violation groups, ${blocking} serious/critical.`);
  if (total > 0) {
    const outFile = path.join(os.tmpdir(), 'bk-a11y-report.json');
    fs.writeFileSync(outFile, JSON.stringify(results, null, 2));
    console.log('Full report: ' + outFile);
  }
  process.exit(blocking > 0 ? 1 : 0);
}

main().catch((err) => {
  console.error('A11y audit failed:', err.message);
  process.exit(2);
});
