import { existsSync } from 'node:fs'
import { defineConfig } from '@playwright/test'

const windowsChrome = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'
const executablePath = process.env.CHROME_PATH || (process.platform === 'win32' && existsSync(windowsChrome) ? windowsChrome : undefined)
const browserName = process.env.WW_BROWSER || 'chromium'
if (browserName !== 'chromium' && browserName !== 'firefox' && browserName !== 'webkit') {
    throw new Error('WW_BROWSER must be chromium, firefox or webkit.')
}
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
        browserName, launchOptions:browserName === 'chromium' ? {executablePath} : {},
        locale:'en-IE', timezoneId:'Europe/Brussels', colorScheme:'light',
        trace:'off', video:'off', screenshot:'off', actionTimeout: 7500,
    },
})
