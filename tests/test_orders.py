"""Places real orders in a browser on the test site. Start tests/setup.sh first, then run: python3 tests/test_orders.py"""
import hashlib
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

    def open(self, url='', **settings):
        self.at = site('flow', settings)
        self.page = self.browser.new_context(viewport={'width': 390, 'height': 844}).new_page()
        self.page.on('pageerror', lambda e: self.errors.append(str(e)))
        self.page.route(re.compile(r'facebook\.net|googletagmanager|tiktok\.com'), lambda r: r.abort())
        self.page.goto(self.at['url'] + url)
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


def saving_changes_nothing(s):
    """Every setting must be on a screen, or saving would empty it. Unusual values, so a lost one shows."""
    site('settings', dict(TRACK, base='page', noindex=1, shop_manager=0, wipe=1, lead_days=33, max_orders=77, gmap='AIzaTest', css='.x{}', js='var x=1;', track=0, fb_ids='sku'))
    s.open(deals=[FIX2], up_on=1, coupon_auto='ten', images=0, sticky=0, summary=0, remember=0, tab_anim=1, btn_lock=1, layout='one', badge_pos='name', block_hours=5, free_min=5000, ty_steps=1, ty_anim=0,
           ty_phone='01700000000', thanks_url=SITE + '/shop/', co_css='.a{}', co_js='var a=1;', ty_css='.b{}', ty_js='var b=1;', width=700, radius=4, heading='Hi', btn_note='Note', texts={'pay': 'Pay here', 'ty_help': 'Help?', 'tab': 'Come back'})
    before = site('dump')
    c = s.browser.new_context(viewport={'width': 1300, 'height': 900})
    c.add_cookies([{'name': k, 'value': v, 'url': SITE} for k, v in site('login').items()])
    a = c.new_page()
    a.on('pageerror', lambda e: s.errors.append(str(e)))
    a.goto(f"{SITE}/wp-admin/admin.php?page=amarcheckout-flows&flow={s.at['flow']}&tab=products")
    a.click('.ac-save')
    a.wait_for_function("document.querySelector('.ac-state').textContent === 'Saved'")
    a.goto(SITE + '/wp-admin/admin.php?page=amarcheckout-settings')
    tabs = [u for u in a.eval_on_selector_all('.ac-global .ac-nav a', 'x => x.map(e => e.href)') if 'tab=updates' not in u]
    for u in tabs:
        a.goto(u)
        a.click('button:has-text("Save Settings")')
        a.wait_for_selector('.ac-note.ok[role=status]')
    after = json.loads(json.dumps(site('dump')).replace('\\r\\n', '\\n'))  # Browsers send line ends their own way.
    for part in before:
        same('changed ' + part, {k: (v, after[part].get(k)) for k, v in before[part].items() if after[part].get(k) != v}, {})


TRACK = {'fb': '123456789', 'fb_token': 'good', 'gtm': 'GTM-TEST1', 'ga': 'G-TEST1', 'tt': 'CTESTTESTTEST', 'track_all': 1}


def sent(page):
    """Events in the browser, as (tool, event, value, event ID). The real tools never load here."""
    page.wait_for_function('window.amarcoTrack && window.amarcoTrack.on')  # The script runs after the page is read.
    page.wait_for_timeout(200)
    return page.evaluate('''() => {
        const out = [], list = x => Array.from(x);
        list(fbq.queue).map(list).filter(a => a[0] === 'track' && a[1] !== 'PageView').forEach(a => out.push(['fb', a[1], a[2].value, a[3].eventID]));
        list(dataLayer).forEach(a => { if (a.event_id) { out.push(['gtm', a.event, a.ecommerce.value, a.event_id]); } else if (a[0] === 'event') { out.push(['ga', a[1], a[2].value, null]); } });
        list(ttq).filter(a => a[0] === 'track').forEach(a => out.push(['tt', a[1], a[2].value, a[3].event_id]));
        return out;
    }''')


def names(events, tool):
    return [e[1] for e in events if e[0] == tool]


def tracking_of_a_flow(s):
    site('settings', TRACK)
    site('meta')
    p = s.open(url='?fbclid=Click_1-x&utm_source=facebook&utm_campaign=winter', deals=[FIX2])
    s.plus(1)
    s.fill()
    p.wait_for_timeout(500)
    e = sent(p)
    same('Meta in the browser', names(e, 'fb'), ['ViewContent', 'AddToCart', 'InitiateCheckout'])
    same('data layer', names(e, 'gtm'), ['view_item', 'add_to_cart', 'begin_checkout'])
    same('Google Analytics', names(e, 'ga'), ['view_item', 'add_to_cart', 'begin_checkout'])
    same('TikTok', names(e, 'tt'), ['ViewContent', 'AddToCart', 'InitiateCheckout'])
    same('value of the cart after the discount', e[[x[1] for x in e].index('AddToCart')][2], 870)
    m = site('meta')
    same('Meta from the server', sorted((x['event_name'], x['event_id']) for x in m), sorted((x[1], x[3]) for x in e if x[0] == 'fb'))
    o = s.order()
    e = sent(s.page)
    same('one purchase each', [(x[0], x[1], x[2]) for x in e], [('fb', 'Purchase', 870), ('gtm', 'purchase', 870), ('ga', 'purchase', 870), ('tt', 'CompletePayment', 870)])
    s.page.reload()
    same('none after a refresh', sent(s.page), [])
    site('queue')
    m = site('meta')
    same('purchases from the server', [(x['event_name'], x['event_id'], x['custom_data']['value'], x['custom_data']['currency']) for x in m], [('Purchase', f"order-{o['id']}", 870, 'BDT')])
    same('same event ID', e[0][3], m[0]['event_id'])
    who = m[0]['user_data']
    same('ad click', who['fbc'].endswith('.Click_1-x'), True)
    same('phone, hashed with the country code', who['ph'], hashlib.sha256(('88' + s.phone).encode()).hexdigest())
    same('nothing readable', s.phone in json.dumps(m) or 'Rahim' in json.dumps(m), False)
    site('status', {'id': o['id'], 'to': 'completed'})
    site('queue')
    same('no second purchase', site('meta'), [])


def tracking_of_the_shop(s):
    site('settings', TRACK)
    s.open()
    p = s.page
    site('meta')
    p.goto(SITE + '/product/product-b/')
    p.wait_for_timeout(300)
    same('product page', [x[1:3] for x in sent(p)][0], ['ViewContent', 900])
    with p.expect_navigation():
        p.click('.single_add_to_cart_button')
    same('add to cart', 'AddToCart' in names(sent(p), 'fb'), True)
    p.goto(SITE + '/checkout/')
    p.wait_for_timeout(500)
    same('normal checkout', names(sent(p), 'fb'), ['InitiateCheckout'])
    same('server', sorted(x['event_name'] for x in site('meta') if x['event_name'] != 'ViewContent'), ['AddToCart', 'InitiateCheckout'])
    site('settings', dict(TRACK, track_all=0))
    p.goto(SITE + '/product/product-b/')
    same('off outside the flows', p.evaluate('typeof fbq'), 'undefined')


def meta_refuses(s):
    site('settings', dict(TRACK, fb_token='bad'))
    s.open()
    s.order()
    s.page.close()
    site('queue')
    same('nothing arrived', [x for x in site('meta') if x['event_name'] == 'Purchase'], [])
    site('settings', TRACK)
    site('queue')
    same('sent again later', [x['event_name'] for x in site('meta')], ['Purchase'])


def no_tracking_without_ids(s):
    p = s.open()
    same('no script', p.locator('script[src*="track.js"]').count(), 0)


def real_sales(s):
    ids = []
    for _ in range(4):
        s.open(url='?utm_source=facebook&utm_campaign=sales-test')
        ids.append(s.order()['id'])
    site('status', {'id': ids[0], 'to': 'completed'})
    site('status', {'id': ids[1], 'to': 'cancelled'})
    site('status', {'id': ids[2], 'to': 'refunded'})

    def row():
        return [(int(r['n']), int(r['o']), int(r['d']), int(r['x']), float(r['v'])) for r in site('sales')['campaigns'] if r['campaign'] == 'sales-test']
    same('orders, open, delivered, lost, sales', row(), [(4, 1, 1, 2, 1140.0)])
    before = site('sales')['states']
    same('value of returned orders', before['returned'], [1, 570])
    site('forget_sales')
    site('queue')
    same('orders from before are read', (site('sales')['ready'], site('sales')['states']), (True, before))


TESTS = [plain_order, every_two, at_least_two, best_rule_and_free_delivery, add_button, coupon_bump_and_discount, coupon_instead_of_discount, upsell,
         forged_total, mistakes_under_the_field, refresh_keeps_answers, page_is_light, incomplete_order, save_in_admin, saving_changes_nothing,
         tracking_of_a_flow, tracking_of_the_shop, meta_refuses, no_tracking_without_ids, real_sales]

if __name__ == '__main__':
    failed = 0
    with sync_playwright() as play:
        browser = play.chromium.launch(args=['--no-proxy-server'])
        for t in TESTS:
            if len(sys.argv) > 1 and t.__name__ not in sys.argv[1:]:
                continue
            shop = Shop(browser)
            site('settings')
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
