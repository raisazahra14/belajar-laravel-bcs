import { existsSync } from 'node:fs';
import { defineConfig } from '@playwright/test';

const windowsEdgePaths = [
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
  'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
];
const windowsChromePaths = [
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
];

function resolveBrowserChannel() {
  if (process.env.PLAYWRIGHT_BROWSER_CHANNEL) {
    return process.env.PLAYWRIGHT_BROWSER_CHANNEL;
  }
  if (process.platform === 'win32') {
    if (windowsEdgePaths.some((p) => existsSync(p))) return 'msedge';
    if (windowsChromePaths.some((p) => existsSync(p))) return 'chrome';
  }
  return undefined;
}

const channel = resolveBrowserChannel();

export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 120_000,
  expect: {
    timeout: 10_000,
  },
  reporter: [['list']],
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://127.0.0.1:8010',
    headless: true,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    ...(channel ? { channel } : {}),
  },
});
