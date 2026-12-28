"""Places real orders in a browser on the test site. Start tests/setup.sh first, then run: python3 tests/test_orders.py"""
import json
import os
import re
import subprocess
import sys
import traceback

from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
WP = os.environ.get('WP_DIR', '/tmp/amarco-test')
SITE = 'http://localhost:8099'
FIX2 = {'by': 'every', 'min': '2', 'type': 'fixed', 'val': '200'}
count = 0


def site(do, data=None):
    r = subprocess.run(['php', os.path.join(HERE, 'site.php'), WP, do, json.dumps(data or {})], capture_output=True, text=True, check=True)
    return json.loads(r.stdout) if r.stdout else None


def same(what, got, want):
    if got != want:
        raise AssertionError(f'{what}: got {got!r}, expected {want!r}')


class Shop:
    def __init__(self, browser):
        self.browser, self.errors = browser, []

    def open(self, **settings):
        self.at = site('flow', settings)
        self.page = self.browser.new_context(viewport={'width': 390, 'height': 844}).new_page()
        self.page.on('pageerror', lambda e: self.errors.append(str(e)))
        self.page.goto(self.at['url'])
        self.page.wait_for_timeout(300)
        return self.page

    def fill(self):
        global count
        count += 1
        self.phone = f'017{count:08d}'
        self.page.fill('[name=name]', 'Rahim')
        self.page.fill('[name=phone]', self.phone)
        self.page.fill('[name=address]', 'Mirpur, Dhaka')

    def plus(self, n):
        for _ in range(n):
            self.page.click('[data-step="1"]:visible')

    def total(self):
        return float(re.sub(r'[^\d.]', '', self.page.inner_text('.of-total span:last-child')))

    def press(self):
        self.page.click('.of-form button[type=submit]')

    def order(self):
        """Orders, and checks that shown, stored and thanked totals agree."""
        self.fill()
        shown = self.total()
        self.press()
        self.page.wait_for_url('**/*amarco-order=*', timeout=30000)
        o = site('order')
        same('phone on the order', o['phone'], self.phone)
        same('order total and shown total', o['total'], shown)
        same('total on the thank you page', self.total(), shown)
        return o


def plain_order(s):
    p = s.open()
    same('hidden value in the page', 'hidden-value-x' in p.content(), False)
    o = s.order()
    same('total', o['total'], 570.0)
    same('status', o['status'], 'processing')
    same('own field', o['slot'], 'Morning')
    same('hidden field', o['source'], 'hidden-value-x')
    same('hidden value on the thank you page', 'hidden-value-x' in s.page.content(), False)


def every_two(s):
    for pieces, off in ((1, 0), (2, 200), (3, 200), (4, 400), (6, 600)):
        s.open(deals=[FIX2])
        s.plus(pieces - 1)
        same(f'discount for {pieces}', s.order()['deal'], float(-off))


def at_least_two(s):
    s.open(deals=[dict(FIX2, by='qty')])
    s.plus(3)
    same('discount counts once', s.order()['deal'], -200.0)


def best_rule_and_free_delivery(s):
    s.open(deals=[dict(FIX2, by='qty', val='100'), {'by': 'qty', 'min': '3', 'type': 'percent', 'val': '10'}, {'by': 'sum', 'min': '1500', 'type': 'ship'}])
    s.plus(2)
    o = s.order()
    same('10 percent beats 100', o['deal'], -150.0)
    same('free delivery', o['total'], 1350.0)


def add_button(s):
    p = s.open(deals=[FIX2])
    p.click('[data-add]')
    same('quantity', p.input_value('.of-offer:has(:checked) .of-qty input'), '2')
    same('total', s.total(), 870.0)


def coupon_bump_and_discount(s):
    p = s.open(deals=[FIX2])
    s.plus(1)
    p.check('[name=bump]')
    p.click('.of-cfold summary')
    p.fill('.of-code', 'ten')
    p.click('.of-coupon button')
    p.wait_for_function("document.querySelector('.of-coupon small').textContent.includes('TEN')")
    o = s.order()
    same('coupon', o['coupon'], 120.0)
    same('discount', o['deal'], -200.0)
    same('total', o['total'], 950.0)


def coupon_instead_of_discount(s):
    p = s.open(deals=[FIX2], deal_coupon=0)
    s.plus(1)
    p.click('.of-cfold summary')
    p.fill('.of-code', 'ten')
    p.click('.of-coupon button')
    p.wait_for_function("document.querySelector('.of-coupon small').textContent.includes('TEN')")
    o = s.order()
    same('coupon only', (o['coupon'], o['deal']), (100.0, 0))


def upsell(s):
    p = s.open(up_on=1)
    s.fill()
    s.press()
    p.click('.of-modal .of-btn')
    p.wait_for_url('**/*amarco-order=*', timeout=30000)
    o = site('order')
    same('items and total', (o['items'], o['total']), (2, 770.0))


def forged_total(s):
    p = s.open()
    before = site('order')
    p.route('**/admin-ajax.php', lambda r: r.continue_(post_data=re.sub(r'(name="shown"\r\n\r\n)\d+', r'\g<1>1', r.request.post_data or '')) if 'amarco_order' in (r.request.post_data or '') else r.continue_())
    s.fill()
    s.press()
    p.wait_for_selector('.of-error:visible')
    same('no new order', site('order')['id'], before['id'])


def mistakes_under_the_field(s):
    p = s.open()
    before = site('order')
    s.press()
    same('all empty fields are named', p.locator('.of-why').count(), 3)
    same('first one has the focus', p.evaluate('document.activeElement.name'), 'name')
    s.fill()
    same('gone when filled in', p.locator('.of-why').count(), 0)
    p.fill('[name=phone]', '0171')
    p.locator('[name=phone]').blur()
    p.wait_for_selector('.of-field:has([name=phone]) .of-why')
    s.press()
    p.wait_for_timeout(800)
    same('no order with a wrong phone number', site('order')['id'], before['id'])


def refresh_keeps_answers(s):
    p = s.open()
    s.plus(1)
    s.fill()
    p.check('[value=Evening]')
    p.wait_for_timeout(1300)
    p.reload()
    p.wait_for_timeout(300)
    same('after a refresh', (p.input_value('[name=name]'), p.is_checked('[value=Evening]'), s.total()), ('Rahim', True, 1070.0))


def page_is_light(s):
    p = s.open()
    same('files WooCommerce wants in advance', p.locator('link[rel=prefetch],link[rel=prerender]').count(), 0)


def incomplete_order(s):
    p = s.open(deals=[FIX2])
    s.plus(1)
    s.fill()
    p.wait_for_timeout(2500)
    p.close()
    c = s.browser.new_context()
    c.add_cookies([{'name': k, 'value': v, 'url': SITE} for k, v in site('login').items()])
    a = c.new_page()
    a.goto(SITE + '/wp-admin/admin.php?page=amarcheckout-leads')
    a.locator('tr', has_text=s.phone).locator('a:has-text("confirm")').click()
    a.wait_for_function("/870/.test(document.querySelector('.ac-lsum').textContent)")
    a.click('[data-do=order]')
    a.wait_for_url('**/*ordered=*')
    o = site('order')
    same('confirmed by phone', (o['phone'], o['total'], o['deal']), (s.phone, 870.0, -200.0))


def save_in_admin(s):
    s.open(deals=[FIX2])
    c = s.browser.new_context(viewport={'width': 1300, 'height': 900})
    c.add_cookies([{'name': k, 'value': v, 'url': SITE} for k, v in site('login').items()])
    a = c.new_page()
    a.on('pageerror', lambda e: s.errors.append(str(e)))
    a.goto(f"{SITE}/wp-admin/admin.php?page=amarcheckout-flows&flow={s.at['flow']}&tab=products")
    a.click('.ac-save')
    a.wait_for_function("document.querySelector('.ac-state').textContent === 'Saved'")
    s.page.reload()
    s.page.wait_for_timeout(300)
    s.plus(1)
    same('saving without a change changes nothing', s.order()['total'], 870.0)


TESTS = [plain_order, every_two, at_least_two, best_rule_and_free_delivery, add_button, coupon_bump_and_discount, coupon_instead_of_discount, upsell,
         forged_total, mistakes_under_the_field, refresh_keeps_answers, page_is_light, incomplete_order, save_in_admin]

if __name__ == '__main__':
    failed = 0
    with sync_playwright() as play:
        browser = play.chromium.launch(args=['--no-proxy-server'])
        for t in TESTS:
            if len(sys.argv) > 1 and t.__name__ not in sys.argv[1:]:
                continue
            shop = Shop(browser)
            try:
                t(shop)
                same('JavaScript errors', shop.errors, [])
                print('ok    ', t.__name__, flush=True)
            except Exception:
                failed += 1
                print('FAILED', t.__name__, flush=True)
                traceback.print_exc()
        browser.close()
    log = os.path.join(WP, 'debug.log')
    ours = [x for x in open(log, encoding='utf-8') if 'amarcheckout' in x.lower()] if os.path.exists(log) else []
    if ours:
        failed += 1
        print('FAILED PHP messages of the plugin:', *ours[:10], sep='\n')
    sys.exit(1 if failed else 0)
