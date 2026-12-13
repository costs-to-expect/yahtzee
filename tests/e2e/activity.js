// The activity section of the signed-in score sheet: the scores saved through a public link, and the signed-in sheet, show
// up in it, a Yahtzee stands out, it keeps reading by itself, and a public page has no activity at all
const L = require('./lib');
let pass = 0, fail = 0;
function ok(cond, msg) { if (cond) { pass++; console.log('  ok   ' + msg); } else { fail++; console.log('  FAIL ' + msg); } }
const txt = async (page, sel) => ((await page.textContent(sel)) || '').replace(/\s+/g, ' ').trim();
const row = (s, i) => `[data-section=${s}][data-id=${i}]`;
const settle = (page, ms = 600) => page.waitForTimeout(ms);

(async () => {
    const b = await L.browser();
    const errors = [];
    const watch = p => { p.on('pageerror', e => errors.push('pageerror ' + e.message)); p.on('console', m => { if (m.type() === 'error' && !/status of (4|5)\d\d/.test(m.text())) errors.push('console ' + m.text()); }); };

    const ownerCtx = await L.context(b, 'laptop');
    const owner = await ownerCtx.newPage(); watch(owner);
    const guestCtx = await L.context(b, 'phone');
    const guest = await guestCtx.newPage(); watch(guest);

    // Ben's public link, Ada's sheet is the signed-in one
    async function benLink() {
        await owner.goto(L.APP + '/home');
        await owner.click('[data-dialog-open=share-dialog]');
        const links = await owner.$$eval('#share-dialog [data-copy]', els => els.map(e => e.dataset.copy));
        const names = await owner.$$eval('#share-dialog li', els => els.map(e => e.textContent.replace(/\s+/g, ' ').trim()));
        return links[names.findIndex(n => n.startsWith('B'))];
    }

    console.log('Nothing has been scored yet');
    await L.scenario('busy');
    L.seedTokens('g-1', [['p-1', 'Ada'], ['p-2', 'Ben'], ['p-3', 'Cleo']], false);
    await L.login(owner);
    const link = await benLink();
    await owner.goto(L.APP + '/game/g-1/player/p-1/score-sheet');
    await owner.waitForSelector('#activity');
    await settle(owner, 800);
    ok((await txt(owner, '#activity-heading')) === 'Activity', 'there is an Activity section');
    ok((await txt(owner, '#activity')).includes('appear here'), 'it says scores will appear: ' + await txt(owner, '#activity'));
    ok((await txt(owner, '#activity + p')).includes('every 30 seconds'), 'and how often it looks');

    console.log('Ben scores through his public link');
    await guest.goto(link);
    await guest.waitForSelector('#upper-list');
    ok((await guest.$('#activity')) === null && (await guest.$('#activity-heading')) === null, 'his page has no Activity section');
    ok(!(await guest.content()).includes('/activity'), 'and no address for it');
    await guest.click(row('upper', 'fives'));
    await guest.click('[data-count="2"]');
    await settle(guest);
    await guest.click(row('lower', 'large_straight'));
    await guest.click('[data-score="40"]');
    await settle(guest);
    await guest.click(row('lower', 'yahtzee'));
    await guest.click('[data-score="50"]');
    await settle(guest);

    await owner.goto(L.APP + '/game/g-1/player/p-1/score-sheet');
    await owner.waitForSelector('#activity li strong');
    await settle(owner, 800);
    const lines = await owner.$$eval('#activity li', els => els.map(e => e.textContent.replace(/\s+/g, ' ').trim()));
    ok(lines.length === 3, 'three entries (' + lines.length + ')');
    ok(lines[0].startsWith('Ben scored a Yahtzee! (50)'), 'the newest is first: ' + lines[0]);
    ok(lines[1].startsWith('Ben scored a large straight (40)'), 'then the straight: ' + lines[1]);
    ok(lines[2].startsWith('Ben scored two fives (10)'), 'then the fives: ' + lines[2]);
    ok(lines[0].includes('just now'), 'it says when: ' + lines[0]);
    ok(await owner.$eval('#activity li:first-child', e => e.className.includes('bg-amber-50')), 'the Yahtzee stands out');

    console.log('Ada scores on her own sheet, it is in the activity too');
    await owner.click(row('upper', 'sixes'));
    await owner.click('[data-count="1"]');
    await settle(owner);

    console.log('The section keeps reading by itself (about 30 seconds)');
    await owner.waitForTimeout(32000);
    const later = await owner.$$eval('#activity li', els => els.map(e => e.textContent.replace(/\s+/g, ' ').trim()));
    ok(later.length === 4, 'four entries (' + later.length + ')');
    ok(later[0].startsWith('Ada scored one six (6)'), 'Ada\'s own score is the newest: ' + later[0]);
    ok(await owner.$eval('#activity li:first-child', e => e.className.includes('bg-brand-50')), 'and it is marked as new');

    console.log('The address needs a signed-in player');
    const visitor = await (await L.context(b, 'laptop')).newPage();
    await visitor.goto(L.APP + '/');
    const status = await visitor.evaluate(() => fetch('/game/g-1/activity', { headers: { Accept: 'application/json' }, redirect: 'manual' }).then(r => r.type === 'opaqueredirect' ? 302 : r.status));
    ok(status === 302 || status === 401, 'a guest is sent away (' + status + ')');

    console.log('Errors: ' + errors.length);
    errors.forEach(e => console.log('  ' + e));
    ok(errors.length === 0, 'no script errors');
    await b.close();
    console.log(`\n${pass} passed, ${fail} failed`);
    process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
