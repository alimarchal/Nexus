/*
 * Account opening workflow: browser walk-through (Playwright, outside the Pest suite).
 *
 * Logs in as each seeded role and runs two cases through the whole route on a running copy of the app:
 *   case 1 (new form):  maker -> checker returns -> maker resubmits -> checker approves -> desk officer picks, sets the
 *                       risk category, raises an observation -> branch answers, sends to the maker for a data change ->
 *                       maker resubmits -> checker sends the answers up -> officer closes it, sends to Compliance ->
 *                       Compliance clears -> desk manager adds a second officer and reassigns -> that officer approves ->
 *                       manager confirms and pushes to the core banking sandbox -> "completed"
 *   case 2 (old form):  maker -> checker approves -> officer approves -> manager declines -> "declined"
 * Every screen is captured at 1366x900, the main screens again at 390x844 (with a no-horizontal-overflow check), and both
 * passes are recorded as video. Browser console errors fail the run.
 *
 * Usage (the app served with the migrated database, the core banking sandbox on):
 *   WALK_URL=http://127.0.0.1:8099 WALK_MYSQL="mysql -uroot nexus_walk" WALK_OUT=/tmp/walk node tests/Browser/aof-walkthrough.cjs
 * Seeded logins use password@999 (AOF_DEFAULT_USER_PASSWORD). WALK_ADMIN is a super admin for the settings screens.
 */
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const BASE = process.env.WALK_URL || 'http://127.0.0.1:8099';
const MYSQL = process.env.WALK_MYSQL || 'mysql -uroot nexus_walk';
const OUT = process.env.WALK_OUT || path.join(process.cwd(), 'storage', 'app', 'walkthrough');
const PASSWORD = process.env.WALK_PASSWORD || 'password@999';
const BRANCH = process.env.WALK_BRANCH || '0001';
const ADMIN = process.env.WALK_ADMIN || 'walk.admin@bankajk.com';

const people = {
    maker: `maker${BRANCH}@bankajk.com`,
    checker: `manager${BRANCH}@bankajk.com`,
    manager: 'aof.desk.manager@bankajk.com',
    compliance: 'aof.compliance@bankajk.com',
};
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');

const sql = (query) => execSync(`${MYSQL} -N -B`, { input: query, encoding: 'utf8' }).trim();
const refId = (table, code) => sql(`select id from ${table} where code='${code}' limit 1`);
const slug = (name) => name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '');

const branch = sql(`select concat(b.id, '|', b.region_id, '|', r.name) from branches b join regions r on r.id = b.region_id where b.code='${BRANCH}'`).split('|');
const [branchId, regionId, regionName] = branch;
people.officer = `aof.desk.${slug(regionName)}@bankajk.com`;
const otherRegion = sql(`select name from regions where id <> ${regionId} order by id limit 1`);
people.officerTwo = `aof.desk.${slug(otherRegion)}@bankajk.com`;

const problems = [];
const offline = (context) => context.route((url) => !url.href.startsWith(BASE), (route) => route.abort());
const log = (...args) => console.log(new Date().toISOString().slice(11, 19), ...args);
let shotNumber = 0;

function watch(page, label) {
    page.on('console', (message) => {
        // Fonts or scripts from other hosts (blocked in a sandbox without internet) are not the app's errors.
        const source = message.location()?.url || '';
        if (message.type() === 'error' && (source === '' || source.startsWith(BASE))) {
            problems.push(`${label} console: ${message.text()} @ ${page.url()}`);
        }
    });
    page.on('pageerror', (error) => problems.push(`${label} page error: ${error.message} @ ${page.url()}`));
}

async function shot(page, name, folder = 'desktop') {
    const dir = path.join(OUT, folder);
    fs.mkdirSync(dir, { recursive: true });
    shotNumber += 1;
    const file = path.join(dir, `${String(shotNumber).padStart(2, '0')}-${name}.png`);
    await page.screenshot({ path: file, fullPage: true });

    return file;
}

/** A part of the screen for the Urdu help guides: an element, or the visible window when the selector is null. */
async function part(page, selector, name) {
    const dir = path.join(OUT, 'help');
    fs.mkdirSync(dir, { recursive: true });
    const file = path.join(dir, `${name}.png`);
    if (selector === null) {
        await page.screenshot({ path: file });
    } else {
        await page.locator(selector).first().screenshot({ path: file });
    }
}

async function login(context, page, who) {
    // Leave the page first: a request still in flight (the notification bell's first fetch) would otherwise set the
    // previous user's session cookie again after it is cleared.
    await page.goto('about:blank');
    await context.clearCookies();
    await page.goto(`${BASE}/login`);
    await page.fill('#email', who);
    await page.fill('#password', PASSWORD);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type="submit"]')]);
    if (page.url().includes('/login')) {
        throw new Error(`Login failed for ${who}`);
    }
    log('logged in as', who);
}

const token = (page) => page.locator('meta[name="csrf-token"]').getAttribute('content');

async function stageOf(page, id) {
    await page.goto(`${BASE}/workspace/account-openings/${id}`);

    return page.locator('#workflow').getAttribute('data-stage');
}

async function expectStage(page, id, expected) {
    const stage = await stageOf(page, id);
    if (stage !== expected) {
        throw new Error(`Case ${id}: expected stage "${expected}", found "${stage}"`);
    }
    log(`  case ${id.slice(0, 8)} is at ${stage}`);
}

/** Clicks an action button of the open case page; actions that need a reason open their box first. */
async function act(page, action, reason = null) {
    const form = page.locator(`#workflow form:has(button[data-action="${action}"])`).first();
    if ((await form.count()) === 0) {
        throw new Error(`No "${action}" button on ${page.url()}`);
    }
    if (reason !== null) {
        await form.locator(`button[data-action="${action}"]`).click();
        await form.locator('textarea[name="reason"]').fill(reason);
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), form.locator('button[type="submit"]').click()]);
    } else {
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), form.locator(`button[data-action="${action}"]`).click()]);
    }
    const error = page.locator('[role="alert"].bg-red-50, .ak-alert-error, [data-flash="error"]');
    if (await error.count()) {
        log('  message:', (await error.first().innerText()).slice(0, 200));
    }
    log(`  ${action} done`);
}

async function post(page, url, data, method = 'POST', multipart = false) {
    const fields = { _token: await token(page), ...(method === 'POST' ? {} : { _method: method }), ...data };
    const response = await page.request.post(`${BASE}${url}`, multipart ? { multipart: fields, maxRedirects: 0 } : { form: fields, maxRedirects: 0 });

    return response;
}

/** A new-form case at the maker's branch, filled through the step endpoints (same as the feature tests). */
async function newFormCase(page) {
    await page.goto(`${BASE}/workspace/account-openings/create`);
    await shot(page, 'maker-create-new-form');
    const created = await post(page, '/workspace/account-openings', {
        branch_id: branchId, aof_form_type: 'individual_joint_sole',
        customer_category_id: refId('customer_categories', 'INDIVIDUAL'), request_date: new Date().toISOString().slice(0, 10),
    });
    const id = (created.headers().location || '').match(/account-openings\/([0-9a-f-]{36})/)[1];
    const step = (name, data, multipart = false) => post(page, `/workspace/account-openings/${id}/steps/${name}`, data, 'PUT', multipart);

    await step('cif', { full_name: 'Walkthrough Customer', date_of_birth: '1990-05-04', gender_id: refId('genders', 'MALE') });
    await step('identification', {
        'identifications[0][identification_document_type_id]': refId('identification_document_types', 'CNIC'),
        'identifications[0][document_number]': '81303-7654321-1',
        'addresses[permanent_residential][city]': 'Muzaffarabad',
        'contacts[mobile][1][country_code]': '+92', 'contacts[mobile][1][value]': '3001234567',
    });
    await step('compliance', { is_pep: '0' });
    await step('account', {
        title_of_account: 'Walkthrough Customer', opening_date: new Date().toISOString().slice(0, 10),
        account_product_id: refId('account_products', 'PLS'), currency_id: refId('currencies', 'PKR'),
        operating_instruction_id: refId('operating_instructions', 'SINGLY'), terms_and_conditions_accepted: '1',
    });
    const customerId = sql(`select customer_id from account_opening_requests where id='${id}'`);
    await step('holders', {
        'holders[0][customer_id]': customerId, 'holders[0][holder_role]': 'primary', 'holders[0][is_signatory]': '1',
        'holders[0][signature_image]': { name: 'sig.png', mimeType: 'image/png', buffer: PNG },
        'holders[0][thumb_image]': { name: 'thumb.png', mimeType: 'image/png', buffer: PNG },
    }, true);
    await step('cdd', { 'income_sources[]': refId('income_sources', 'SALARIED'), 'account_purposes[]': refId('account_purposes', 'SAVING') });
    log('case 1 (new form) created', id);

    return id;
}

async function oldFormCase(page) {
    await page.goto(`${BASE}/workspace/account-openings/create?edition=old`);
    await shot(page, 'maker-create-old-form');
    const created = await post(page, '/workspace/account-openings', { form_edition: 'old', branch_id: branchId, request_date: new Date().toISOString().slice(0, 10) });
    const id = (created.headers().location || '').match(/account-openings\/([0-9a-f-]{36})/)[1];
    const data = {
        account_nature: 'individual', individual_kind: 'single', title_of_account: 'Walkthrough Old Form', key_word: 'Kashmir2026',
        mailing_tehsil_district: 'Muzaffarabad', mailing_city: 'Muzaffarabad', mailing_telephone: '05822-1234',
        a1_name: 'Walkthrough Old Form', a1_parent_relation: 'so', a1_parent_name: 'Hussain Raza', a1_gender: 'male',
        a1_marital_status: 'married', a1_nationality: 'Pakistani', a1_country_of_residence: 'Pakistan', a1_occupation: 'private_service',
        introducer_name: 'Imran Khan', introducer_bank_branch: 'BAJK Main Branch', introducer_account_no: '0012345',
        authorized_by_name: 'Manager One', authorized_by_employee_no: 'E-1', checker_name: 'Checker One', checker_employee_no: 'E-2',
        terms_accepted: '1',
    };
    await post(page, `/workspace/account-openings/${id}/paper`, Object.fromEntries(Object.entries(data).map(([k, v]) => [`data[${k}]`, v])), 'PUT');
    log('case 2 (old form) created', id);

    return id;
}

async function overflowCheck(page, label) {
    const { scroll, client } = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
    if (scroll > client + 1) {
        problems.push(`horizontal overflow at 390px on ${label}: scrollWidth ${scroll} > clientWidth ${client}`);
    }
}

(async () => {
    fs.rmSync(OUT, { recursive: true, force: true });
    fs.mkdirSync(path.join(OUT, 'video'), { recursive: true });
    const browser = await chromium.launch();

    // ---------------- Desktop pass, recorded ----------------
    const desktop = await browser.newContext({ viewport: { width: 1366, height: 900 }, recordVideo: { dir: path.join(OUT, 'video'), size: { width: 1366, height: 900 } } });
    await offline(desktop);
    const page = await desktop.newPage();
    watch(page, 'desktop');
    const result = {};

    try {
        // Maker starts both cases and submits.
        await login(desktop, page, people.maker);
        await page.goto(`${BASE}/workspace/account-openings/inbox`);
        await shot(page, 'maker-my-work');
        const one = await newFormCase(page);
        const two = await oldFormCase(page);
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await shot(page, 'maker-case-ready-to-submit');
        await act(page, 'submit');
        await shot(page, 'maker-case-submitted-locked');
        await part(page, '#workflow', 'new-show-submitted');
        await page.goto(`${BASE}/workspace/account-openings/${two}`);
        await act(page, 'submit');
        await expectStage(page, one, 'branch_check');

        // Checker returns case 1, approves case 2.
        await login(desktop, page, people.checker);
        await page.goto(`${BASE}/workspace/account-openings/inbox`);
        await shot(page, 'checker-queue');
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await shot(page, 'checker-case');
        await part(page, '#workflow', 'checker');
        await act(page, 'return', 'Walkthrough: the mobile number does not match the CNIC copy.');
        await page.goto(`${BASE}/workspace/account-openings/${two}`);
        await act(page, 'approve');
        await expectStage(page, one, 'maker');

        // Maker corrects and resubmits; checker approves.
        await login(desktop, page, people.maker);
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await shot(page, 'maker-returned-case');
        await act(page, 'submit');
        await login(desktop, page, people.checker);
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await act(page, 'approve');
        await expectStage(page, one, 'desk_review');

        // Desk officer: queue, pick, risk, observation down to the branch.
        await login(desktop, page, people.officer);
        await page.goto(`${BASE}/workspace/account-openings/inbox`);
        await shot(page, 'officer-region-queue');
        await part(page, null, 'inbox');
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await act(page, 'pick');
        await page.selectOption('#risk_category_id', { label: 'High (Compliance suggested)' });
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('form[data-risk-form] button[type="submit"]')]);
        await shot(page, 'officer-picked-risk-set');
        await part(page, '#workflow', 'desk');
        await page.locator('.aof-opin').first().click();
        await page.fill('#observation_body', 'Walkthrough: please attach the customer\'s salary certificate.');
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('dialog[data-raise-dialog] button[type="submit"]')]);
        await shot(page, 'officer-observation-draft');
        await act(page, 'observe');
        await expectStage(page, one, 'branch_observation');

        // Branch checker answers with a file, sends to the maker for a data change; maker resubmits; checker sends up.
        await login(desktop, page, people.checker);
        await page.goto(`${BASE}/workspace/account-openings/inbox?tab=observations`);
        await shot(page, 'checker-observations-tab');
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        const reply = page.locator('form:has(textarea[id^="reply_"])').first();
        await reply.locator('textarea').fill('Salary certificate attached; the maker will update the income field.');
        await reply.locator('input[type="file"]').setInputFiles({ name: 'salary-certificate.png', mimeType: 'image/png', buffer: PNG });
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), reply.locator('button[type="submit"]').click()]);
        await shot(page, 'checker-observation-answered');
        await part(page, '#observations', 'observation');
        await act(page, 'send_to_maker', 'Walkthrough: update the expected monthly income.');
        await login(desktop, page, people.maker);
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await shot(page, 'maker-correction');
        await act(page, 'resubmit');
        await login(desktop, page, people.checker);
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await act(page, 'answer_up');
        await expectStage(page, one, 'desk_review');

        // Officer closes the observation and sends to Compliance.
        await login(desktop, page, people.officer);
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.locator('form[data-observation-close] button[type="submit"]').first().click()]);
        await shot(page, 'officer-observation-closed');
        await act(page, 'send_to_compliance', 'Walkthrough: High risk, please review the source of funds.');
        await expectStage(page, one, 'compliance_review');

        // Compliance picks and clears.
        await login(desktop, page, people.compliance);
        await page.goto(`${BASE}/workspace/account-openings/inbox`);
        await shot(page, 'compliance-queue');
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await act(page, 'pick');
        await shot(page, 'compliance-case');
        await part(page, '#workflow', 'compliance');
        await act(page, 'clear', 'Walkthrough: source of funds verified, no adverse media.');
        await expectStage(page, one, 'desk_review');

        // Desk manager: board, adds a second officer to the region desk, reassigns the case.
        await login(desktop, page, people.manager);
        await page.goto(`${BASE}/workspace/account-openings/desk`);
        await shot(page, 'manager-desk-board');
        await part(page, null, 'board');
        await page.goto(`${BASE}/workspace/account-openings/desk/members`);
        const officerTwoId = sql(`select id from users where email='${people.officerTwo}'`);
        const added = await post(page, '/workspace/account-openings/desk/members', { queue_key: `desk:region:${regionId}`, user_id: officerTwoId });
        if (added.status() >= 400) {
            throw new Error(`Adding a desk member failed: ${added.status()}`);
        }
        await page.goto(`${BASE}/workspace/account-openings/desk/members`);
        await shot(page, 'manager-desk-members');
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await shot(page, 'manager-case-at-desk');
        const reassign = page.locator('form[data-reassign-form]');
        await reassign.locator('button[type="button"]').click();
        await reassign.locator('#reassign_user').selectOption(officerTwoId);
        await reassign.locator('#reassign_reason').fill('Walkthrough: the first officer is on leave.');
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), reassign.locator('button[type="submit"]').click()]);
        log('  reassigned to', people.officerTwo);

        // Second officer approves to the manager; officer approves case 2 too.
        await login(desktop, page, people.officerTwo);
        await page.goto(`${BASE}/workspace/account-openings/inbox?tab=mine`);
        await shot(page, 'officer-two-mine');
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await act(page, 'approve');
        await expectStage(page, one, 'manager_confirm');
        await login(desktop, page, people.officer);
        await page.goto(`${BASE}/workspace/account-openings/${two}`);
        await act(page, 'pick');
        await page.selectOption('#risk_category_id', { label: 'Low' });
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('form[data-risk-form] button[type="submit"]')]);
        await act(page, 'approve');
        await expectStage(page, two, 'manager_confirm');

        // Manager pushes case 1 (sandbox accepts -> completed) and declines case 2.
        await login(desktop, page, people.manager);
        await page.goto(`${BASE}/workspace/account-openings/${one}`);
        await shot(page, 'manager-confirm');
        await part(page, '#workflow', 'manager');
        await act(page, 'push_core_banking');
        await page.goto(`${BASE}/workspace/account-openings/${two}`);
        await act(page, 'decline', 'Walkthrough: the introducer account is closed.');
        result.one = await stageOf(page, one);
        await shot(page, 'case-1-completed');
        await part(page, 'aside.aof-side', 'timeline');
        result.two = await stageOf(page, two);
        await shot(page, 'case-2-declined');
        await page.goto(`${BASE}/workspace/account-openings/${one}/print`);
        await shot(page, 'case-1-print-audit');
        result.oneId = one;
        result.twoId = two;

        // Admin screens.
        await login(desktop, page, ADMIN);
        for (const [url, name] of [['/settings/workflows', 'admin-workflows'], ['/settings/risk-categories', 'admin-risk-categories'], ['/settings/designations', 'admin-designations'], ['/guides/account-opening-workflow', 'help-workflow-guide']]) {
            await page.goto(`${BASE}${url}`);
            await shot(page, name);
            if (name === 'admin-risk-categories') {
                await part(page, null, 'risk');
            }
        }
        const published = sql("select v.id from workflow_versions v join workflow_definitions d on d.id = v.definition_id where d.`key`='account_opening' and v.status='published' order by v.id desc limit 1");
        await page.goto(`${BASE}/settings/workflows/versions/${published}`);
        await shot(page, 'admin-workflow-version-chart');
        await part(page, '[data-workflow-chart]', 'editor');
        const makerId = sql(`select id from users where email='${people.maker}'`);
        await page.goto(`${BASE}/settings/users/${makerId}`);
        await shot(page, 'admin-user-profile-log');
    } catch (error) {
        problems.push(`desktop flow stopped: ${error.message}`);
        await shot(page, 'failure').catch(() => {});
    }
    await desktop.close();

    // ---------------- Phone pass (390x844), recorded ----------------
    const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, recordVideo: { dir: path.join(OUT, 'video'), size: { width: 390, height: 844 } } });
    await offline(phone);
    const mobile = await phone.newPage();
    watch(mobile, 'phone');
    const visits = [
        [people.maker, ['/workspace/account-openings/inbox', '/workspace/account-openings', result.oneId && `/workspace/account-openings/${result.oneId}`]],
        [people.checker, ['/workspace/account-openings/inbox', result.oneId && `/workspace/account-openings/${result.oneId}`]],
        [people.officer, ['/workspace/account-openings/inbox', result.twoId && `/workspace/account-openings/${result.twoId}`]],
        [people.compliance, ['/workspace/account-openings/inbox?tab=participated']],
        [people.manager, ['/workspace/account-openings/desk', '/workspace/account-openings/desk/members', result.oneId && `/workspace/account-openings/${result.oneId}`]],
        [ADMIN, ['/settings/workflows', '/settings/risk-categories', '/settings/designations']],
    ];
    try {
        for (const [who, urls] of visits) {
            await login(phone, mobile, who);
            for (const url of urls.filter(Boolean)) {
                await mobile.goto(`${BASE}${url}`);
                await mobile.waitForLoadState('networkidle');
                await overflowCheck(mobile, `${who} ${url}`);
                await shot(mobile, `${who.split('@')[0]}-${url.replace(/[^a-z0-9]+/gi, '-').replace(/-[0-9a-f]{8}-[0-9a-f-]{27}/, '-case').slice(0, 50)}`, 'phone');
            }
        }
    } catch (error) {
        problems.push(`phone pass stopped: ${error.message}`);
    }
    await phone.close();
    await browser.close();

    log(`case 1 (new form): ${result.one}`);
    log(`case 2 (old form): ${result.two}`);
    fs.writeFileSync(path.join(OUT, 'result.json'), JSON.stringify({ ...result, problems }, null, 2));
    if (problems.length) {
        console.log('PROBLEMS:\n' + problems.join('\n'));
    }
    const ok = result.one === 'completed' && result.two === 'declined' && problems.length === 0;
    console.log(ok ? 'WALKTHROUGH OK' : 'WALKTHROUGH FAILED');
    process.exit(ok ? 0 : 1);
})();
