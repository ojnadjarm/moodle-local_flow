import { defineConfig } from '@playwright/test';

// Runs against a Moodle site with the demo fixture (cli/fixture.php); LF_RESET, when set, resets it first.
export default defineConfig({
  testDir: '.',
  testMatch: '*.e2e.ts',
  globalSetup: './reset.ts',
  timeout: 90_000,
  workers: 1,
  reporter: 'list',
  use: {
    baseURL: process.env.LF_BASE_URL ?? 'http://localhost:8052',
    viewport: { width: 1366, height: 900 },
    launchOptions: {
      args: ['--mute-audio'],
      ...(process.env.LF_CHROMIUM ? { executablePath: process.env.LF_CHROMIUM } : {}),
    },
  },
});
