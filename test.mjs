// Opens both playgrounds in Chrome and clicks Help. Usage: node test.mjs [address of the playground] [folder for screenshots]
import { chromium } from 'playwright-core';

const base = process.argv[2] ?? 'http://127.0.0.1:8940/';
const shots = process.argv[3];
const browser = await chromium.launch({ channel: 'chrome' });

async function check(version) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  const page = await context.newPage();
  page.on('pageerror', (error) => console.log(version, '[pageerror]', error.message));
  await page.goto(`${base}?joomla=${version}${version === '3.10' ? '&php=8.3' : ''}&url=/administrator/index.php%3Foption%3Dcom_content%26view%3Darticles`);
  const started = Date.now();
  await page.waitForFunction(() => window.joomlaPlayground || document.querySelector('#status.error'), null, { timeout: 100000 });
  const frame = page.frameLocator('#joomla');
  await frame.locator('#toolbar-help, joomla-toolbar-button#toolbar-help').first().waitFor({ timeout: 60000 });
  console.log(version, 'ready in', Date.now() - started, 'ms:', await frame.locator('h1').first().textContent().then((t) => t.trim()));
  if (shots) await page.screenshot({ path: `${shots}/pg-${version}.png` });
  const popup = context.waitForEvent('page', { timeout: 20000 });
  await frame.locator('#toolbar-help button').first().click();
  const help = await popup;
  await help.waitForLoadState('load', { timeout: 40000 });
  console.log(version, 'help:', help.url(), '|', await help.title(), '|', (await help.locator('h1, h2').allTextContents()).slice(0, 3).join(' / '));
  if (shots) await help.screenshot({ path: `${shots}/pg-${version}-help.png` });
  await context.close();
}

const results = await Promise.allSettled(['6.2', '3.10'].map(check));
results.forEach((result) => result.reason && console.log('FAILED', result.reason.message.slice(0, 600)));
await browser.close();
process.exit(results.some((result) => result.reason) ? 1 : 0);
