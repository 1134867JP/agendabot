import { defineConfig, devices } from '@playwright/test';

const porta = Number(process.env.E2E_PORT ?? 8010);

export default defineConfig({
    testDir: 'tests/e2e',
    timeout: 30_000,
    retries: process.env.CI ? 1 : 0,
    workers: 1,
    reporter: process.env.CI ? [['github'], ['list']] : 'list',
    use: {
        baseURL: `http://127.0.0.1:${porta}`,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        trace: 'off',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'desktop', use: { ...devices['Desktop Chrome'], launchOptions: { executablePath: process.env.E2E_CHROMIUM } } },
        { name: 'celular', use: { ...devices['Pixel 7'], launchOptions: { executablePath: process.env.E2E_CHROMIUM } } },
    ],
    webServer: {
        command: 'bash tests/e2e/servidor.sh',
        url: `http://127.0.0.1:${porta}/login`,
        timeout: 120_000,
        reuseExistingServer: !process.env.CI,
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
