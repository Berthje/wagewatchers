import { existsSync } from 'node:fs'
import { defineConfig } from '@playwright/test'

const windowsChrome = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'
const executablePath = process.env.CHROME_PATH || (process.platform === 'win32' && existsSync(windowsChrome) ? windowsChrome : undefined)
export default defineConfig({
    testDir: './tests/browser',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    forbidOnly: true,
    reporter: 'list',
    timeout: 50_000,
    expect: { timeout: 8_000 },
    use: {
        baseURL: 'http://127.0.0.1:8176', viewport:{width:1440,height:936},
        browserName:'chromium', launchOptions:{executablePath},
        locale:'en-IE', timezoneId:'Europe/Brussels', colorScheme:'light',
        trace:'off', video:'off', screenshot:'off', actionTimeout: 7500,
    },
})
