import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';
import { chromium } from '@playwright/test';

const __dirname = dirname(fileURLToPath(import.meta.url));
const rootDir = resolve(__dirname, '../..');
const collectionPath = resolve(rootDir, 'docs/postman/LogistikKu_API_v1.postman_collection.json');
const environmentPath = resolve(rootDir, 'docs/postman/LogistikKu_Local.postman_environment.json');
const sqlitePath = resolve(rootDir, 'storage/framework/testing/postman-runner.sqlite');

function parseCliArgs(argv) {
  let screenshotPath = null;
  let port = Number(process.env.POSTMAN_PORT || 8011);

  for (let i = 0; i < argv.length; i += 1) {
    if (argv[i] === '--screenshot' && argv[i + 1]) {
      screenshotPath = resolve(rootDir, argv[i + 1]);
      i += 1;
    } else if (argv[i] === '--port' && argv[i + 1]) {
      port = Number(argv[i + 1]);
      i += 1;
    }
  }

  return { screenshotPath, port };
}

const { screenshotPath, port } = parseCliArgs(process.argv.slice(2));
const baseUrl = `http://127.0.0.1:${port}`;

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
  throw new Error(`Server Laravel Postman runner tidak merespons di ${url} dalam ${timeoutMs} ms`);
}

function replaceVariables(input, envMap) {
  if (typeof input !== 'string') return input;

  return input.replace(/\{\{([A-Za-z0-9_$]+)\}\}/g, (_, key) => {
    if (key === '$timestamp') return String(Math.floor(Date.now() / 1000));
    if (key === '$randomInt') return String(Math.floor(Math.random() * 1000));
    if (key === '$guid') return crypto.randomUUID();
    if (envMap.has(key)) return String(envMap.get(key) ?? '');

    return `{{${key}}}`;
  });
}

function createExpectation(actual) {
  const state = {
    negated: false,
    includeMode: false,
    allMode: false,
  };

  function check(cond, msg) {
    const ok = state.negated ? !cond : Boolean(cond);
    assert.ok(ok, state.negated ? `Did not expect: ${msg}` : msg);
  }

  function formatTypeCheck(typeName) {
    const t = String(typeName).toLowerCase();
    let matches = false;
    if (t === 'array') matches = Array.isArray(actual);
    else if (t === 'object') matches = actual !== null && typeof actual === 'object' && !Array.isArray(actual);
    else if (t === 'string') matches = typeof actual === 'string';
    else if (t === 'number') matches = typeof actual === 'number' && !Number.isNaN(actual);
    else if (t === 'boolean') matches = typeof actual === 'boolean';
    else matches = typeof actual === t;

    check(matches, `Expected ${JSON.stringify(actual)} to be a ${typeName}`);
    return proxy;
  }

  const proxy = new Proxy(
    {},
    {
      get(_, prop) {
        if (prop === 'to' || prop === 'be' || prop === 'have' || prop === 'and' || prop === 'with') {
          return proxy;
        }
        if (prop === 'not') {
          state.negated = !state.negated;
          return proxy;
        }
        if (prop === 'all') {
          state.allMode = true;
          state.includeMode = false;
          return proxy;
        }
        if (prop === 'include') {
          state.includeMode = true;
          const includeFn = (...args) => {
            if (args.length === 0) return proxy;
            const target = args[0];
            if (Array.isArray(actual)) {
              check(actual.includes(target), `Expected array ${JSON.stringify(actual)} to include ${JSON.stringify(target)}`);
            } else if (typeof actual === 'string') {
              check(actual.includes(String(target)), `Expected string to include ${target}`);
            } else {
              assert.fail(`Unsupported include() target on type ${typeof actual}`);
            }
            return proxy;
          };

          return new Proxy(includeFn, {
            get(targetObj, subProp) {
              if (subProp in targetObj) {
                return targetObj[subProp];
              }
              return proxy[subProp];
            },
          });
        }
        if (prop === 'true') {
          check(actual === true, `Expected ${JSON.stringify(actual)} to be true`);
          return proxy;
        }
        if (prop === 'false') {
          check(actual === false, `Expected ${JSON.stringify(actual)} to be false`);
          return proxy;
        }
        if (prop === 'null') {
          check(actual === null, `Expected ${JSON.stringify(actual)} to be null`);
          return proxy;
        }
        if (prop === 'empty') {
          const isEmpty =
            actual == null
              ? true
              : Array.isArray(actual) || typeof actual === 'string'
                ? actual.length === 0
                : Object.keys(actual).length === 0;
          check(isEmpty, `Expected ${JSON.stringify(actual)} to be empty`);
          return proxy;
        }
        if (prop === 'a' || prop === 'an') {
          return formatTypeCheck;
        }
        if (prop === 'eql' || prop === 'equal') {
          return (expected) => {
            if (state.negated) {
              assert.notDeepStrictEqual(actual, expected);
            } else {
              assert.deepStrictEqual(actual, expected);
            }
            return proxy;
          };
        }
        if (prop === 'match') {
          return (regex) => {
            check(regex.test(String(actual ?? '')), `Expected ${JSON.stringify(actual)} to match ${regex}`);
            return proxy;
          };
        }
        if (prop === 'oneOf') {
          return (choices) => {
            check(Array.isArray(choices) && choices.includes(actual), `Expected ${JSON.stringify(actual)} to be one of ${JSON.stringify(choices)}`);
            return proxy;
          };
        }
        if (prop === 'property') {
          return (name) => {
            const hasProp = actual !== null && typeof actual === 'object' && Object.prototype.hasOwnProperty.call(actual, name);
            check(hasProp, `Expected object to have property "${name}"`);
            return proxy;
          };
        }
        if (prop === 'keys') {
          return (...rawKeys) => {
            const expectedKeys = (Array.isArray(rawKeys[0]) ? rawKeys[0] : rawKeys).map(String);
            const actualKeys = actual && typeof actual === 'object' ? Object.keys(actual) : [];
            if (state.allMode && !state.includeMode) {
              assert.deepStrictEqual([...actualKeys].sort(), [...expectedKeys].sort());
            } else {
              for (const key of expectedKeys) {
                check(actualKeys.includes(key), `Expected object keys ${JSON.stringify(actualKeys)} to include "${key}"`);
              }
            }
            return proxy;
          };
        }
        return undefined;
      },
    },
  );

  return proxy;
}

function buildHeadersAdapter(rawHeaders) {
  const normalized = new Map();
  rawHeaders.forEach((value, key) => {
    normalized.set(key.toLowerCase(), value);
  });

  return {
    get: (name) => normalized.get(String(name).toLowerCase()) ?? null,
    has: (name) => normalized.has(String(name).toLowerCase()),
  };
}

function buildAuthHeader(requestSpec, rootAuth, envMap) {
  const effectiveAuth = requestSpec.auth ?? rootAuth;
  if (!effectiveAuth || effectiveAuth.type === 'noauth') {
    return null;
  }

  if (effectiveAuth.type === 'bearer') {
    const tokenEntry = (effectiveAuth.bearer || []).find((entry) => entry.key === 'token');
    const token = replaceVariables(tokenEntry?.value ?? '', envMap).trim();
    if (token !== '') {
      return `Bearer ${token}`;
    }
  }

  return null;
}

async function executeHttp(requestSpec, rootAuth, envMap) {
  const method = String(requestSpec.method || 'GET').toUpperCase();
  const rawUrl = typeof requestSpec.url === 'string' ? requestSpec.url : requestSpec.url?.raw || '';
  const url = replaceVariables(rawUrl, envMap);

  const headers = {};
  for (const h of requestSpec.header || []) {
    if (h?.disabled) continue;
    headers[h.key] = replaceVariables(String(h.value ?? ''), envMap);
  }

  const hasExplicitAuth = Object.keys(headers).some((k) => k.toLowerCase() === 'authorization');
  if (!hasExplicitAuth) {
    const authHeader = buildAuthHeader(requestSpec, rootAuth, envMap);
    if (authHeader) {
      headers.Authorization = authHeader;
    }
  }

  let body;
  if (requestSpec.body?.mode === 'raw' && method !== 'GET' && method !== 'HEAD') {
    body = replaceVariables(String(requestSpec.body.raw ?? ''), envMap);
  }

  const startedAt = performance.now();
  const response = await fetch(url, { method, headers, body });
  const textBody = await response.text();
  const durationMs = Math.max(1, Math.round(performance.now() - startedAt));
  const payloadBytes = Buffer.byteLength(textBody, 'utf8');

  let parsedJson = null;
  try {
    parsedJson = JSON.parse(textBody);
  } catch {
    parsedJson = null;
  }

  return {
    url,
    method,
    status: response.status,
    statusText: response.statusText || '',
    durationMs,
    payloadBytes,
    headers: buildHeadersAdapter(response.headers),
    textBody,
    parsedJson,
  };
}

async function runPostmanScript(execLines, envMap, rootAuth, responseRecord) {
  const scriptCode = Array.isArray(execLines) ? execLines.join('\n') : String(execLines || '');
  if (scriptCode.trim() === '') {
    return [];
  }

  const testResults = [];
  const pendingSendRequests = [];

  const pm = {
    environment: {
      get: (key) => envMap.get(String(key)),
      set: (key, value) => {
        envMap.set(String(key), value === undefined || value === null ? '' : String(value));
      },
      has: (key) => envMap.has(String(key)),
    },
    expect: (val) => createExpectation(val),
    test: (name, fn) => {
      try {
        fn();
        testResults.push({ name, passed: true, error: null });
      } catch (err) {
        testResults.push({ name, passed: false, error: err?.message || String(err) });
      }
    },
    sendRequest: (spec, callback) => {
      const normalizedSpec =
        typeof spec === 'string'
          ? { method: 'GET', url: spec, header: [] }
          : {
              method: spec.method || 'GET',
              url: spec.url,
              auth: { type: 'noauth' },
              header: Object.entries(spec.header || {}).map(([key, value]) => ({ key, value })),
              body: spec.body,
            };

      const p = (async () => {
        try {
          const res = await executeHttp(normalizedSpec, rootAuth, envMap);
          const callbackRes = {
            code: res.status,
            status: res.statusText,
            headers: res.headers,
            text: () => res.textBody,
            json: () => {
              if (res.parsedJson === null) {
                throw new Error('Response is not valid JSON');
              }
              return res.parsedJson;
            },
          };
          callback?.(null, callbackRes);
        } catch (err) {
          callback?.(err, null);
        }
      })();

      pendingSendRequests.push(p);
      return p;
    },
    response: responseRecord
      ? {
          code: responseRecord.status,
          status: responseRecord.statusText,
          responseTime: responseRecord.durationMs,
          headers: responseRecord.headers,
          text: () => responseRecord.textBody,
          json: () => {
            if (responseRecord.parsedJson === null) {
              throw new Error(`Response for ${responseRecord.url} is not valid JSON: ${responseRecord.textBody.slice(0, 200)}`);
            }
            return responseRecord.parsedJson;
          },
          to: {
            have: {
              status: (expectedCode) => {
                assert.strictEqual(
                  responseRecord.status,
                  expectedCode,
                  `Expected HTTP ${expectedCode} but received ${responseRecord.status} (${responseRecord.textBody.slice(0, 200)})`,
                );
              },
            },
          },
        }
      : undefined,
  };

  const context = vm.createContext({
    pm,
    console,
    JSON,
    Date,
    Math,
    Number,
    String,
    Array,
    Object,
    RegExp,
  });

  vm.runInContext(scriptCode, context, { timeout: 5000 });

  while (pendingSendRequests.length > 0) {
    const batch = pendingSendRequests.splice(0, pendingSendRequests.length);
    await Promise.all(batch);
  }

  return testResults;
}

function flattenItems(items, folderTrail = []) {
  const flattened = [];
  for (const item of items || []) {
    if (Array.isArray(item.item)) {
      flattened.push(...flattenItems(item.item, [...folderTrail, item.name]));
    } else if (item.request) {
      flattened.push({
        folder: folderTrail.join(' / '),
        name: item.name,
        event: item.event || [],
        request: item.request,
      });
    }
  }
  return flattened;
}

function formatBytes(bytes) {
  if (bytes >= 1024) {
    return `${(bytes / 1024).toFixed(2)} KB`;
  }
  return `${bytes} B`;
}

function escapeHtml(text) {
  return String(text)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');
}

function statusTextLabel(code) {
  const map = {
    200: '200 OK',
    201: '201 Created',
    202: '202 Accepted',
    204: '204 No Content',
    400: '400 Bad Request',
    401: '401 Unauthorized',
    403: '403 Forbidden',
    404: '404 Not Found',
    409: '409 Conflict',
    422: '422 Unprocessable Content',
    429: '429 Too Many Requests',
  };
  return map[code] || String(code);
}

function methodColors(method) {
  switch (method.toUpperCase()) {
    case 'GET':
      return { bg: '#DCFCE7', fg: '#15803D' };
    case 'POST':
      return { bg: '#FEF3C7', fg: '#B45309' };
    case 'PUT':
      return { bg: '#DBEAFE', fg: '#1D4ED8' };
    case 'PATCH':
      return { bg: '#EDE9FE', fg: '#6D28D9' };
    case 'DELETE':
      return { bg: '#FEE2E2', fg: '#B91C1C' };
    default:
      return { bg: '#E2E8F0', fg: '#334155' };
  }
}

function buildRunnerReportHtml(summary) {
  const rowsHtml = summary.results
    .map((item) => {
      const m = methodColors(item.method);
      const isOk = item.status >= 200 && item.status < 300;
      const testsHtml = item.tests
        .map(
          (t) => `<span class="test-pill ${t.passed ? 'pass' : 'fail'}">
            <span class="badge">${t.passed ? 'PASS' : 'FAIL'}</span>
            <span>${escapeHtml(t.name)}</span>
          </span>`,
        )
        .join('');

      return `<div class="req-card">
        <div class="req-top">
          <div class="req-title-wrap">
            <span class="method-badge" style="background:${m.bg};color:${m.fg}">${escapeHtml(item.method)}</span>
            <span class="req-folder">${escapeHtml(item.folder)}</span>
            <span class="sep">&rsaquo;</span>
            <span class="req-name">${escapeHtml(item.name)}</span>
          </div>
          <div class="req-meta">
            <span class="req-url">${escapeHtml(item.url)}</span>
            <span class="status-pill ${isOk ? 'ok' : 'err'}">${escapeHtml(statusTextLabel(item.status))} &middot; ${item.durationMs} ms &middot; ${formatBytes(item.payloadBytes)}</span>
          </div>
        </div>
        <div class="tests-row">${testsHtml}</div>
      </div>`;
    })
    .join('\n');

  return `<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8" />
<title>Postman Collection Runner — LogistikKu RESTful API v1</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #F1F5F9; color: #0F172A; }
  .topbar { background: #1E242B; color: #F8FAFC; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; }
  .brand { display: flex; align-items: center; gap: 10px; font-weight: 600; font-size: 14px; }
  .pm-logo { background: #FF6C37; color: #fff; font-weight: 800; font-size: 11px; padding: 4px 6px; border-radius: 5px; }
  .env-pill { background: #0F172A; border: 1px solid #334155; color: #38BDF8; padding: 5px 12px; border-radius: 6px; font-size: 12px; font-weight: 500; }
  .container { max-width: 1380px; margin: 18px auto 26px; padding: 0 22px; }
  .summary-card { background: #fff; border: 1px solid #E2E8F0; border-radius: 10px; padding: 18px 22px; margin-bottom: 14px; }
  .summary-card h1 { margin: 0 0 4px; font-size: 20px; }
  .subtitle { color: #64748B; font-size: 12px; margin-bottom: 14px; }
  .kpi-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px; }
  .kpi-box { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 8px 12px; display: flex; justify-content: space-between; align-items: center; font-size: 12px; }
  .kpi-label { color: #64748B; font-weight: 600; text-transform: uppercase; font-size: 10.5px; }
  .kpi-val { font-weight: 700; font-size: 13px; }
  .kpi-val.blue { color: #0284C7; }
  .kpi-val.green { color: #16A34A; }
  .tabs { display: flex; gap: 16px; margin: 12px 0 12px; border-bottom: 1px solid #CBD5E1; padding-bottom: 8px; font-size: 12px; font-weight: 600; }
  .tab-active { background: #16A34A; color: #fff; padding: 4px 12px; border-radius: 6px; }
  .tab-muted { color: #475569; padding: 4px 8px; }
  .list { background: #fff; border: 1px solid #E2E8F0; border-radius: 10px; overflow: hidden; }
  .req-card { padding: 10px 16px; border-bottom: 1px solid #E2E8F0; }
  .req-card:last-child { border-bottom: none; }
  .req-top { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 6px; }
  .req-title-wrap { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .method-badge { font-size: 10.5px; font-weight: 800; padding: 2px 7px; border-radius: 4px; min-width: 52px; text-align: center; }
  .req-folder { font-size: 12.5px; font-weight: 600; color: #334155; }
  .sep { color: #94A3B8; }
  .req-name { font-size: 12.5px; font-weight: 700; color: #0F172A; }
  .req-meta { display: flex; align-items: center; gap: 12px; flex-shrink: 0; }
  .req-url { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 11px; color: #64748B; max-width: 390px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .status-pill { font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 5px; }
  .status-pill.ok { background: #DCFCE7; color: #15803D; }
  .status-pill.err { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
  .tests-row { display: flex; flex-wrap: wrap; gap: 8px; padding-left: 60px; }
  .test-pill { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; color: #334155; }
  .test-pill .badge { font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 4px; }
  .test-pill.pass .badge { background: #16A34A; color: #fff; }
  .test-pill.fail .badge { background: #DC2626; color: #fff; }
</style>
</head>
<body>
  <div class="topbar">
    <div class="brand">
      <span class="pm-logo">PM</span>
      <span>Postman Collection Runner &mdash; LogistikKu API v1 Full Parity</span>
    </div>
    <div class="env-pill">Env: LogistikKu API v1 &mdash; Local Environment</div>
  </div>
  <div class="container">
    <div class="summary-card">
      <h1>LogistikKu RESTful API v1 &mdash; Full 24-Route &amp; OWASP Run Results</h1>
      <div class="subtitle">Ran ${escapeHtml(summary.ranAtWib)} &bull; Source: Collection Runner (docs/postman/LogistikKu_API_v1.postman_collection.json) &bull; Host: ${escapeHtml(summary.baseUrl)}</div>
      <div class="kpi-grid">
        <div class="kpi-box"><span class="kpi-label">Iterations</span><span class="kpi-val">1 / 1</span></div>
        <div class="kpi-box"><span class="kpi-label">Requests</span><span class="kpi-val blue">${summary.totalRequests} / ${summary.totalRequests} Executed</span></div>
        <div class="kpi-box"><span class="kpi-label">Passed Tests</span><span class="kpi-val green">${summary.passedTests} / ${summary.totalTests} (${summary.passRate}%)</span></div>
        <div class="kpi-box"><span class="kpi-label">Failed</span><span class="kpi-val">${summary.failedTests} Failed</span></div>
        <div class="kpi-box"><span class="kpi-label">Duration</span><span class="kpi-val">${summary.totalDurationMs} ms</span></div>
        <div class="kpi-box"><span class="kpi-label">Avg Resp Time</span><span class="kpi-val">${summary.avgDurationMs} ms</span></div>
      </div>
    </div>
    <div class="tabs">
      <span class="tab-active">Passed (${summary.passedTests})</span>
      <span class="tab-muted">Failed (${summary.failedTests})</span>
      <span class="tab-muted">All Tests (${summary.totalTests})</span>
    </div>
    <div class="list">
      ${rowsHtml}
    </div>
  </div>
</body>
</html>`;
}

function renderRunnerScreenshotWithPython(summary, targetPath) {
  const summaryJsonPath = resolve(rootDir, 'storage/framework/testing/postman-runner-summary.json');
  const pythonScript = resolve(rootDir, 'scripts/postman/render-runner-screenshot.py');
  const venvPython = resolve(rootDir, 'python/.venv/Scripts/python.exe');
  const pythonExe = existsSync(venvPython) ? venvPython : 'python';

  mkdirSync(dirname(summaryJsonPath), { recursive: true });
  writeFileSync(summaryJsonPath, JSON.stringify(summary), 'utf8');

  try {
    runSync(
      pythonExe,
      [pythonScript, '--input', summaryJsonPath, '--output', targetPath],
      'Render screenshot runner via Pillow',
    );
  } finally {
    rmSync(summaryJsonPath, { force: true });
  }
}

async function captureRunnerScreenshot(summary, targetPath) {
  mkdirSync(dirname(targetPath), { recursive: true });

  if (process.env.POSTMAN_SCREENSHOT_BROWSER !== '1') {
    renderRunnerScreenshotWithPython(summary, targetPath);

    return;
  }

  const html = buildRunnerReportHtml(summary);
  const pwTempDir = resolve(rootDir, 'storage/framework/testing/pw-runner-tmp');
  const pwProfileDir = resolve(rootDir, 'storage/framework/testing/pw-runner-profile');
  mkdirSync(pwTempDir, { recursive: true });
  mkdirSync(pwProfileDir, { recursive: true });

  const windowsEdge = [
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
  ].find((p) => existsSync(p));
  const windowsChrome = [
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
  ].find((p) => existsSync(p));

  const launchOptions = {
    headless: true,
    timeout: 10_000,
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1.5,
    args: ['--disable-gpu', '--disable-breakpad', '--disable-crash-reporter', '--no-sandbox'],
    env: {
      ...process.env,
      TEMP: pwTempDir,
      TMP: pwTempDir,
    },
  };

  if (process.platform === 'win32') {
    if (windowsEdge) launchOptions.executablePath = windowsEdge;
    else if (windowsChrome) launchOptions.executablePath = windowsChrome;
  }

  let context = null;
  try {
    context = await chromium.launchPersistentContext(pwProfileDir, launchOptions);
    const page = context.pages()[0] || (await context.newPage());
    await page.setContent(html, { waitUntil: 'load' });
    await page.screenshot({ path: targetPath, fullPage: true });
  } catch {
    renderRunnerScreenshotWithPython(summary, targetPath);
  } finally {
    if (context) {
      await context.close();
    }
    try {
      rmSync(pwProfileDir, { recursive: true, force: true });
      rmSync(pwTempDir, { recursive: true, force: true });
    } catch {
      // Abaikan jika OS masih melepas kunci berkas sesaat
    }
  }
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
      // Abaikan jika file masih dilepas OS
    }
  }
  for (const cmd of ['config:clear', 'route:clear', 'view:clear']) {
    runSync('php', ['artisan', cmd, '--no-interaction'], `Clear ${cmd} pasca Postman runner`);
  }
}

let exitCode = 0;

try {
  mkdirSync(dirname(sqlitePath), { recursive: true });
  writeFileSync(sqlitePath, '');

  for (const cmd of ['config:clear', 'route:clear', 'view:clear']) {
    runSync('php', ['artisan', cmd, '--no-interaction'], `Clear ${cmd} sebelum Postman runner`);
  }
  runSync('php', ['artisan', 'migrate:fresh', '--force', '--no-interaction'], 'Migrasi database Postman runner');
  runSync('php', ['scripts/postman/seed-postman.php'], 'Seeding fixture Postman runner');

  serverProcess = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`], {
    cwd: rootDir,
    env: sharedEnv,
    stdio: ['ignore', 'ignore', 'pipe'],
  });

  serverProcess.stderr?.on('data', (chunk) => {
    const text = chunk.toString();
    if (text.toLowerCase().includes('fatal') || text.toLowerCase().includes('error')) {
      process.stderr.write(`[laravel-postman] ${text}`);
    }
  });

  await waitForServer(baseUrl);

  const collection = JSON.parse(readFileSync(collectionPath, 'utf8'));
  const environment = JSON.parse(readFileSync(environmentPath, 'utf8'));

  const envMap = new Map();
  for (const entry of environment.values || []) {
    if (entry?.enabled !== false && entry?.key) {
      envMap.set(entry.key, entry.value ?? '');
    }
  }
  envMap.set('base_url', baseUrl);

  const requests = flattenItems(collection.item);
  const results = [];
  const startedSuiteAt = performance.now();

  for (const item of requests) {
    const preEvents = item.event.filter((e) => e.listen === 'prerequest');
    for (const pre of preEvents) {
      await runPostmanScript(pre.script?.exec, envMap, collection.auth, null);
    }

    const response = await executeHttp(item.request, collection.auth, envMap);

    const testResults = [];
    const testEvents = item.event.filter((e) => e.listen === 'test');
    for (const tst of testEvents) {
      const outcomes = await runPostmanScript(tst.script?.exec, envMap, collection.auth, response);
      testResults.push(...outcomes);
    }

    const failedInReq = testResults.filter((t) => !t.passed);
    const statusLabel = failedInReq.length === 0 ? 'PASS' : 'FAIL';
    console.log(`[${statusLabel}] ${item.folder} > ${item.name} -> HTTP ${response.status} (${response.durationMs} ms)`);
    for (const fail of failedInReq) {
      console.error(`  [X] ${fail.name}: ${fail.error}`);
    }

    results.push({
      folder: item.folder,
      name: item.name,
      method: response.method,
      url: response.url,
      status: response.status,
      durationMs: response.durationMs,
      payloadBytes: response.payloadBytes,
      tests: testResults,
    });
  }

  const totalDurationMs = Math.round(performance.now() - startedSuiteAt);
  const allTests = results.flatMap((r) => r.tests);
  const passedTests = allTests.filter((t) => t.passed).length;
  const failedTests = allTests.length - passedTests;
  const avgDurationMs = results.length > 0
    ? (results.reduce((acc, r) => acc + r.durationMs, 0) / results.length).toFixed(1)
    : '0.0';

  const nowWib = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Jakarta',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  }).format(new Date()).replace(',', '') + ' WIB';

  const summary = {
    ranAtWib: nowWib,
    baseUrl,
    totalRequests: results.length,
    totalTests: allTests.length,
    passedTests,
    failedTests,
    passRate: allTests.length > 0 ? Math.round((passedTests / allTests.length) * 100) : 0,
    totalDurationMs,
    avgDurationMs,
    results,
  };

  console.log(`\nSummary: ${summary.totalRequests} requests, ${summary.passedTests}/${summary.totalTests} assertions passed, ${summary.failedTests} failed (${summary.totalDurationMs} ms, avg ${summary.avgDurationMs} ms)`);

  if (screenshotPath && failedTests === 0) {
    await captureRunnerScreenshot(summary, screenshotPath);
    console.log(`Saved runner screenshot to ${screenshotPath}`);
  }

  if (failedTests > 0) {
    exitCode = 1;
  }
} finally {
  cleanup();
}

process.exit(exitCode);
