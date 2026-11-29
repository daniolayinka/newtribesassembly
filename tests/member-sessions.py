import urllib.request,urllib.parse,urllib.error,http.cookiejar,ssl,json,re,html
from pathlib import Path
f=json.loads(Path('/tmp/nta-dual-session-fixture.json').read_text());base='https://ewtribes-wordpress.test'
jar=http.cookiejar.CookieJar()
for c in f['cookies']:
 jar.set_cookie(http.cookiejar.Cookie(0,c['name'],c['value'],None,False,'ewtribes-wordpress.test',False,False,c['path'],True,True,f['expires'],False,None,None,{},False))
client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar),urllib.request.HTTPSHandler(context=ssl._create_unverified_context()))
public=client.open(base+'/').read().decode()
assert 'id="wpadminbar"' not in public and '>Dashboard</a>' not in public and 'aria-label="Sign in"' in public
assert client.open(base+'/wp-admin/').url==base+'/wp-admin/'
print('PASS Admin remains logged into wp-admin while public site is a signed-out visitor')
page=client.open(base+'/sign-in/').read().decode();nonce=re.search(r'name="_wpnonce" value="([^"]+)"',page).group(1)
body=urllib.parse.urlencode({'action':'nta_member','mode':'email_login','email':f['email'],'password':f['password'],'_wpnonce':nonce,'return_to':base+'/account/'}).encode()
r=client.open(base+'/wp-admin/admin-post.php',body);page=r.read().decode()
assert r.url==base+'/account/' and 'Independent member fixture' in page
assert client.open(base+'/wp-admin/').url==base+'/wp-admin/'
assert len([c for c in jar if c.name.startswith('wordpress_logged_in_')]) == 2
print('PASS Member login coexists with the original admin login in one cookie jar')
nonce=re.search(r'data-nonce="([^"]+)"',client.open(base+'/streams/').read().decode()).group(1)
req=urllib.request.Request(base+'/wp-json/nta/v1/feedback',data=b'{}',headers={'Content-Type':'application/json','X-WP-Nonce':nonce})
try: client.open(req);raise AssertionError('Empty feedback unexpectedly accepted')
except urllib.error.HTTPError as e:
 result=json.loads(e.read());assert result['code']=='token',result
print('PASS Frontend REST nonce authenticates the independent member session')
logout=html.unescape(re.search(r'href="([^"]+action=nta_member_logout[^"]+)"',page).group(1))
client.open(logout).read()
assert '/sign-in/' in client.open(base+'/account/').url
assert client.open(base+'/wp-admin/').url==base+'/wp-admin/'
print('PASS Member logout leaves the admin session signed in')
page=client.open(base+'/sign-in/').read().decode();nonce=re.search(r'name="_wpnonce" value="([^"]+)"',page).group(1)
body=urllib.parse.urlencode({'action':'nta_member','mode':'email_login','email':f['email'],'password':f['password'],'_wpnonce':nonce,'return_to':base+'/account/'}).encode()
member_page=client.open(base+'/wp-admin/admin-post.php',body).read().decode()
admin_page=client.open(base+'/wp-admin/').read().decode()
admin_logout=html.unescape(re.search(r"https://[^\"'\s<>]+wp-login\.php\?action=logout[^\"'\s<>]*",admin_page).group(0))
client.open(admin_logout).read()
assert '/wp-login.php' in client.open(base+'/wp-admin/').url
assert 'Independent member fixture' in client.open(base+'/account/').read().decode()
print('PASS Admin logout leaves the member session signed in')
