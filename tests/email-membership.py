"""Real HTTP checks against disposable local fixtures; mail intercepted by the fixture MU plugin."""
import urllib.request,urllib.parse,urllib.error,http.cookiejar,ssl,json,re,html,uuid
from pathlib import Path
base='https://ewtribes-wordpress.test'
fixture=json.loads(Path('/tmp/nta-chat-http-fixtures.json').read_text())
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),urllib.request.HTTPSHandler(context=ssl._create_unverified_context()))
def nonce(page):return re.search(r'name="_wpnonce" value="([^"]+)"',page).group(1)
def form(c,mode,**fields):
 page=c.open(base+'/sign-in/').read().decode()
 data={'action':'nta_member','mode':mode,'_wpnonce':nonce(page),'return_to':base+'/account/',**fields}
 return c.open(base+'/wp-admin/admin-post.php',urllib.parse.urlencode(data).encode())
def request(c,path,method='GET',body=None,token=None):
 headers={'Content-Type':'application/json'}
 if token:headers['X-WP-Nonce']=token
 r=urllib.request.Request(base+path,data=json.dumps(body).encode() if body is not None else None,method=method,headers=headers)
 try:
  with c.open(r) as response:return response.status,json.loads(response.read())
 except urllib.error.HTTPError as e:return e.code,json.loads(e.read())
c=client();email='nta-chat-test-'+uuid.uuid4().hex+'@example.invalid';password=uuid.uuid4().hex+'A!'
r=form(c,'email_register',email=email,password=password,name='Email signup fixture');page=r.read().decode()
assert r.url==base+'/account/' and 'Email signup fixture' in page
assert 'Verify your email' in page
print('PASS Email signup creates account and isolated persistent member session')
attacker=client();forged_nonce=nonce(attacker.open(base+'/sign-in/').read().decode())
try:
 client().open(base+'/wp-admin/admin-post.php',urllib.parse.urlencode({'action':'nta_member','mode':'email_login','email':email,'password':password,'_wpnonce':forged_nonce}).encode())
 raise AssertionError('Cross-browser login nonce accepted')
except urllib.error.HTTPError as error:assert error.code==403
print('PASS Logged-out login nonce is bound to the requesting browser')
mail=[json.loads(line) for line in Path('/tmp/nta-chat-test-mail.jsonl').read_text().splitlines() if email in line]
url=re.search(r'https://\S+action=nta_email_verify\S+',mail[-1]['message']).group(0)
verify=client();page=verify.open(url).read().decode();assert 'Your email is verified' in page
assert '/sign-in/' in verify.open(base+'/account/').url
print('PASS Verification proves email without logging in whoever opens the link')
page=c.open(base+'/account/').read().decode();assert 'Verify your email' not in page
logout=html.unescape(re.search(r'href="([^"]+action=nta_member_logout[^"]+)"',page).group(1));c.open(logout).read()
r=form(c,'email_login',email=email,password=password);assert r.url==base+'/account/'
print('PASS Email/password login works for the newly created account')
# Responder authenticates with invited email, without wp-admin privileges.
support=client();r=form(support,'email_login',email=fixture['responder']['email'],password=fixture['password']);r.read()
page=support.open(base+'/support/').read().decode();assert 'data-support="1"' in page
assert '/wp-login.php' in support.open(base+'/wp-admin/').url
n=re.search(r'data-nonce="([^"]+)"',page).group(1)
code,result=request(support,'/wp-json/nta/v1/feedback/conversations/'+str(fixture['thread']),token=n)
assert code==200 and result['conversation']['name']=='A visitor'
print('PASS Responder signs into frontend inbox and is redirected away from wp-admin')
code,result=request(support,'/wp-json/nta/v1/feedback/conversations/'+str(fixture['thread']),'POST',{'message':'Thanks for letting us know. We are checking the audio.','token':str(uuid.uuid4())},n)
assert code==200 and result['sent']
member=client();form(member,'email_login',email=fixture['member']['email'],password=fixture['password']).read()
page=member.open(base+'/account/').read().decode();n=re.search(r'data-nonce="([^"]+)"',page).group(1)
code,result=request(member,'/wp-json/nta/v1/feedback/conversations/'+str(fixture['thread']),token=n)
assert code==200 and result['messages'][-1]['responder']
print('PASS Real HTTP member session can read the responder reply')
page=c.open(base+'/account/').read().decode();n=re.search(r'data-nonce="([^"]+)"',page).group(1)
code,result=request(c,'/wp-json/nta/v1/feedback/conversations/'+str(fixture['thread']),token=n);assert code==403
print('PASS A separate authenticated email account cannot read another member conversation')
r=form(client(),'email_recover',email=email);assert 'recovery_sent' in r.url;r.read()
mail=[json.loads(line) for line in Path('/tmp/nta-chat-test-mail.jsonl').read_text().splitlines() if email in line]
url=re.search(r'https://\S+mode=reset\S+',mail[-1]['message']).group(0);q=urllib.parse.parse_qs(urllib.parse.urlparse(url).query)
reset=client();r=form(reset,'email_reset',key=q['key'][0],login=q['login'][0],password=password+'new');assert r.url==base+'/account/';r.read()
r=form(client(),'email_reset',key=q['key'][0],login=q['login'][0],password=password+'again');assert 'reset_invalid' in r.url
print('PASS Email recovery resets password and the reset link cannot be reused')

for old_mode in ['login','code','register','recover','link']:
 r=form(client(),old_mode,phone='+2348098765432',password=password)
 assert 'notice=credentials' in r.url,(old_mode,r.url)
 r.read()
print('PASS Retired phone login, SMS, registration, recovery and linking handlers reject requests')
