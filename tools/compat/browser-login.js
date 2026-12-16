// Log in like a person: open a login URL in Chrome, fill the form, submit, report where we end up.
// node browser-login.js <login-url> <password>
const { chromium } = require('playwright-core');
(async () => {
  const [url, pw] = process.argv.slice(2);
  const b = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
  const c = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
  const p = await c.newPage();
  const r = await p.goto(url, { waitUntil: 'load' });
  const hasForm = !!(await p.$('#loginform'));
  let out = `GET ${r.status()} form=${hasForm}`;
  if (hasForm) {
    await p.fill('#user_login', 'admin@example.com');
    await p.fill('#user_pass', pw);
    await Promise.all([p.waitForLoadState('load'), p.click('#wp-submit')]);
    await p.waitForTimeout(800);
    const err = await p.$eval('#login_error', e => e.innerText.trim().slice(0, 140)).catch(() => '');
    out += ` -> ${p.url().replace(/^https:\/\/[^/]+/, '')}${err ? ' | error: ' + err : ''}`;
  }
  console.log(out);
  await b.close();
})();
