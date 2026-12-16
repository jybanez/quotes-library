import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import http from 'node:http';
import { pathToFileURL } from 'node:url';

const origin = 'https://quotes.wizaya.com';
const port = Number(process.env.QUOTE_REVIEW_PORT || 18575);
const { chromium } = await import(pathToFileURL(process.env.QUOTE_REVIEW_PLAYWRIGHT).href);
const pair = [
    ['Callie R. Chappell', '/library/author/91001_callie_r_chappell', 'C'],
    ['Louis J. Muglia', '/library/author/91002_louis_j_muglia', 'L'],
];
const multi = [
    ['Zoe Fixture', '/library/author/91005_zoe_fixture', 'Z'],
    ['Amir Fixture', '/library/author/91003_amir_fixture', 'A'],
    ['Bo Fixture', '/library/author/91004_bo_fixture', 'B'],
];
const oldPath = '/library/author/1611_callie_r_chappell_and_louis_j_muglia';
const sources = '/library/sources/science-technology/';
const sourcePath = url => sources + createHash('sha256').update(url).digest('hex').slice(0, 24);
const pairWork = sourcePath('https://journals.plos.org/plosbiology/article?id=10.1371%2Fjournal.pbio.3001992');
const multiWork = sourcePath('https://example.test/ordered-contributors');

function get(path, headers = {}) {
    return new Promise((resolve, reject) => {
        const response = http.get({hostname:'127.0.0.1',port,path,headers:{ ...headers,host:'quotes.wizaya.com' }}, message => {
            const parts = [];
            message.on('data', part => parts.push(part));
            message.on('end', () => resolve({status:message.statusCode,headers:message.headers,body:Buffer.concat(parts)}));
            message.on('error', reject);
        });
        response.setTimeout(15000, () => response.destroy(new Error('Fixture request timed out')));
        response.on('error', reject);
    });
}

const legacy = await get(oldPath);
assert.equal(legacy.status, 302);
assert.equal(legacy.headers.location, pairWork);
assert.equal((await get('/library/author/1611/portrait')).status, 404);

const browser = await chromium.launch({ executablePath: process.env.QUOTE_REVIEW_CHROMIUM, headless:true });
try {
    for (const width of [1440,390]) {
        const context = await browser.newContext({ viewport:{width,height:900}, isMobile:width===390,hasTouch:width===390 });
        await context.route('**/*', async route => {
            const target = new URL(route.request().url());
            if (target.origin !== origin || route.request().method() !== 'GET') {
                return route.abort();
            }
            return route.fulfill(await get(target.pathname + target.search, route.request().headers()));
        });
        const page = await context.newPage();
        async function visit(path) {
            assert.equal((await page.goto(origin + path, {waitUntil:'domcontentloaded'})).status(), 200, path);
        }
        async function byline(expected) {
            const row = page.locator('.attribution').filter({hasText:'Work by'}).first();
            assert.equal(await row.isVisible(), true);
            assert.deepEqual(await row.locator('a').evaluateAll(links =>
                links.map(link => [link.textContent.trim(),link.getAttribute('href')])), expected.map(item => item.slice(0,2)));
        }
        for (const [entries, quoteId, workPath] of [[pair,4098,pairWork],[multi,91001,multiWork]]) {
            for (const [name, path, letter] of entries) {
                await visit('/library/authors?letter=' + letter);
                assert.equal(await page.locator('a.public-author-result[href="' + path + '"]').count(), 1);
                assert.equal(await page.locator('a[href="' + oldPath + '"]').count(), 0);
                const search = await get('/library/search?q=' + encodeURIComponent(name), {accept:'application/json'});
                assert.equal(search.status, 200);
                const authors = JSON.parse(search.body).results.filter(result => result.type === 'author');
                assert.ok(authors.some(author => author.url === path && author.title === name));
                assert.ok(authors.every(author => author.url !== oldPath));
                await visit(path);
                assert.equal((await page.locator('h1').first().innerText()).trim(), name);
                assert.ok(await page.locator('a[href="/library/quote/' + quoteId + '"]').count());
            }
            await visit(workPath);
            await byline(entries);
            await visit('/library/quote/' + quoteId);
            await byline(entries);
            if (entries === multi) {
                assert.ok(await page.locator('.attribution a[href="/library/author/91006_speaker_fixture"]').count());
            } else {
                assert.equal(await page.locator('a[href="' + oldPath + '"]').count(), 0);
            }
        }
        await visit('/library/quote/91002');
        assert.ok(await page.locator('.attribution a[href="/library/author/91007_named_group_fixture"]').count());
        await visit('/library/quote/91003');
        assert.ok(await page.locator('.attribution a[href="/library/author/91008_first_legacy_fixture"]').count());
        assert.ok(await page.locator('.attribution a[href="/library/author/91009_second_legacy_fixture"]').count());
        console.log(width + 'px: directory, search, contributor profiles, work, quote, speaker, group and legacy pair passed');
        await context.close();
    }
} finally {
    await browser.close();
}
