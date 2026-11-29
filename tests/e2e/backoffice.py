import http.cookiejar
import http.client
import socket
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser


class Forms(HTMLParser):
    def __init__(self, page):
        super().__init__()
        self.forms = []
        self.links = []
        self.form = None
        self.feed(page)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'a' and attrs.get('href'):
            self.links.append(attrs['href'])
        if tag == 'form':
            self.form = (attrs.get('action', ''), {})
            self.forms.append(self.form)
        if tag == 'input' and self.form and attrs.get('name'):
            self.form[1][attrs['name']] = attrs.get('value', '')

    def handle_endtag(self, tag):
        if tag == 'form':
            self.form = None


class LocalConnection(http.client.HTTPConnection):
    def connect(self):
        self.sock = socket.create_connection(CONNECT, self.timeout)


class LocalHandler(urllib.request.HTTPHandler):
    def http_open(self, req):
        assert req.host == 'shop.test'
        return self.do_open(LocalConnection, req)


def request(path, data=None):
    req = urllib.request.Request(urllib.parse.urljoin('http://shop.test/', path),
                                 None if data is None else urllib.parse.urlencode(data, doseq=True).encode())
    with opener.open(req, timeout=20) as response:
        return response.geturl(), response.read().decode('utf-8', errors='replace')


ADDRESS, action = sys.argv[1:]
CONNECT = ('127.0.0.1', int(ADDRESS.rsplit(':', 1)[1]))
opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), LocalHandler(),
                                    urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

if action == 'ready':
    for _ in range(22):
        try:
            _, page = request('/control-panel/')
            if 'passwd' in page:
                break
        except (OSError, urllib.error.URLError) as error:
            last_error = error
        time.sleep(3)
    else:
        raise RuntimeError(f'PrestaShop did not start: {locals().get("last_error")}')
else:
    login_url, login_page = request('/control-panel/')
    login_form, fields = next((form, inputs) for form, inputs in Forms(login_page).forms if 'email' in inputs and 'passwd' in inputs)
    fields.update(email='admin@example.test', passwd='LocalFixtureOnly123!', submitLogin='1')
    dashboard, logged = request(urllib.parse.urljoin(login_url, login_form), fields)
    assert 'controller=AdminLogin' not in dashboard and '/login' not in dashboard
    links = Forms(logged).links
    manage = next(link for link in links if '/modules/manage' in link and '/action/' not in link)
    manage_url = urllib.parse.urlsplit(urllib.parse.urljoin(dashboard, manage))
    manage_path = manage_url.path.rstrip('/').partition('/modules/manage')[0] + '/modules/manage'
    form_url, page = request(urllib.parse.urlunsplit(manage_url._replace(path=manage_path + '/action/configure/clictopay')))
    assert 'ctp_password' in page, 'Module configuration was not rendered after login'
    form, values = next((form, inputs) for form, inputs in Forms(page).forms if 'ctp_password' in inputs)
    values.update(ctp_login='fixture-login', ctp_password='FixtureOnly&Password9!', ctp_mode='test', ctp_language='en',
                  ctp_state='2', ctp_submit='save', ctp_debug='1')
    values['ctp_currencies[]'] = ['TND', 'USD']
    _, rejected = request(urllib.parse.urljoin(form_url, form), dict(values, ctp_token='invalid-fixture'))
    assert 'Invalid security token' in rejected
    _, saved = request(urllib.parse.urljoin(form_url, form), values)
    assert 'ClicToPay settings saved.' in saved
    assert 'fixture-login' in saved
    assert values['ctp_password'] not in saved and 'FixtureOnly' not in saved
    print('Back office: login, settings form, CSRF rejection and save passed')

    try:
        request('/index.php?fc=module&module=clictopay&controller=cron', {'hours': '24'})
    except urllib.error.HTTPError as error:
        assert error.code == 403 and error.read() == b'{"error":"forbidden"}'
    else:
        raise RuntimeError('Unauthenticated cron request was not rejected')
