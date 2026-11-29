"""Local real HTTP OAuth callback tests. Google responses are mocked for this client's header only."""
import urllib.request,urllib.parse,urllib.error,http.cookiejar,ssl,json,re,html,secrets,os
from pathlib import Path
base=os.environ.get('NTA_TEST_BASE_URL','https://ewtribes-wordpress.test');assert urllib.parse.urlparse(base).hostname in ['ewtribes-wordpress.test','localhost'];file=Path('/tmp/nta-google-auth-fixture.json');fixture=json.loads(file.read_text())
class LocalRedirects(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,req,fp,code,msg,headers,newurl):
  if urllib.parse.urlparse(newurl).netloc!=urllib.parse.urlparse(base).netloc:return None
  return super().redirect_request(req,fp,code,msg,headers,newurl)
def client(header=True):
 c=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),urllib.request.HTTPSHandler(context=ssl._create_unverified_context()),LocalRedirects())
 if header:c.addheaders=[('X-NTA-Google-Test',fixture['header'])]
 return c
def start(c):
 page=c.open(base+'/sign-in/').read().decode();nonce=re.search(r'name="_wpnonce" value="([^"]+)"',page).group(1)
 body=urllib.parse.urlencode({'action':'nta_member','mode':'google','_wpnonce':nonce,'return_to':base+'/account/'}).encode()
 try:
  response=c.open(base+'/wp-admin/admin-post.php',body);raise AssertionError('Google redirect missing: '+response.url)
 except urllib.error.HTTPError as error:
  assert error.code==302
  url=error.headers['Location'];assert url.startswith('https://accounts.google.com/o/oauth2/v2/auth?')
  return urllib.parse.parse_qs(urllib.parse.urlparse(url).query)
def callback(c,state,**args):return c.open(base+'/wp-admin/admin-post.php?'+urllib.parse.urlencode({'action':'nta_google_callback','state':state,'code':'fixture-code',**args}))
c=client();query=start(c)
assert query['redirect_uri']==[base+'/wp-admin/admin-post.php?action=nta_google_callback']
assert query['code_challenge_method']==['S256'] and len(query['code_challenge'][0])==43
assert set(query['scope'][0].split())=={'openid','email','profile'}
print('PASS Google start uses redirect/code flow with PKCE and only identity scopes')
r=callback(c,query['state'][0]);page=r.read().decode();assert r.url==base+'/account/' and 'Google member fixture' in page
print('PASS Google verified identity creates a member and signs into the shared account (provider mocked)')
r=callback(c,query['state'][0]);assert 'notice=google' in r.url;r.read()
print('PASS Google callback state cannot be replayed')
other=client();query=start(other);r=callback(client(),query['state'][0]);assert 'notice=google' in r.url;r.read()
print('PASS A callback without the original browser binding cannot sign in')
fixture['email']=fixture['existingEmail'];fixture['sub']='existing-'+fixture['sub'];fixture['name']='Existing Google identity';file.write_text(json.dumps(fixture));file.chmod(0o600)
existing=client();query=start(existing);r=callback(existing,query['state'][0]);page=r.read().decode();assert r.url==base+'/account/' and 'Existing member fixture' in page
print('PASS Verified Google email reuses an existing member account')
normal=client(False);page=normal.open(base+'/sign-in/').read().decode();assert re.search(r'<button[^>]*disabled[^>]*>.*?Continue with Google',page,re.S)
print('PASS Mock credentials never enable Google for ordinary visitors')
