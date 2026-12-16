#!/usr/bin/env python3
"""Fresh, isolated Docker acceptance. Run only in a clean disposable checkout."""
import importlib.util, json, os, re, secrets, socket, subprocess, sys, urllib.request, urllib.error, urllib.parse, http.cookiejar
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('setup_dist',Path(__file__).with_name('setup.py'));setup=importlib.util.module_from_spec(spec);spec.loader.exec_module(setup)

def main():
    import pexpect  # Linux/CI; install in a disposable venv.
    setup.check_environment()
    if any((ROOT/n).exists() for n in ('.env','.env.docker','vendor','node_modules','public/build')):
        raise RuntimeError('Acceptance requires a fresh checkout, no local runtime files')
    setup.docker_env(ROOT/'.env.docker')
    with socket.socket() as s:
        s.bind(('127.0.0.1',0));port=s.getsockname()[1]
    path=ROOT/'.env.docker';text=path.read_text();text=text.replace('JIMNY_HTTP_PORT=8080','JIMNY_HTTP_PORT='+str(port));text+='APP_URL=http://127.0.0.1:'+str(port)+'\nJIMNY_BRAND_NAME="Fresh Test Coffee"\n';path.write_text(text,encoding='utf-8')
    base=['docker','compose','--env-file','.env.docker']
    def run(args): subprocess.run(base+args,cwd=ROOT,check=True,timeout=1200)
    password={r:secrets.token_hex(24) for r in ('admin','owner','kasir')}
    try:
        run(['build']);run(['up','-d','db','--wait'])
        child=pexpect.spawn('docker',base[1:]+['run','--rm','app','php','artisan','jimny:install-fresh'],cwd=str(ROOT),encoding='utf-8',timeout=180)
        try:
            for role,pw in password.items():
                child.expect_exact(role+' name');child.sendline('Synthetic '+role)
                child.expect_exact(role+' email');child.sendline(role+'@example.test')
                child.expect_exact(role+' password');child.sendline(pw)
                child.expect_exact('Confirm password');child.sendline(pw)
            child.expect_exact('Initialize the NEW empty database');child.sendline('yes')
            child.expect_exact('Fresh installation complete');child.expect(pexpect.EOF)
        finally: child.close(force=True)
        if child.exitstatus!=0: raise RuntimeError('Interactive installer failed')
        run(['up','-d','--wait'])
        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self,*args,**kwargs):return None
        def request(op,path,data=None):
            try:r=op.open('http://127.0.0.1:'+str(port)+path,data=data,timeout=20)
            except urllib.error.HTTPError as err:r=err
            with r:return r.status,r.headers,r.read(2*1024*1024)
        op=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
        assert request(op,'/up')[0]==200
        assert request(op,'/register')[0] in (404,405)
        assert request(op,'/login',b'email=invalid&password=invalid')[0]==419
        for role,allowed,denied in [('admin','/admin/dashboard','/owner/dashboard'),('owner','/owner/dashboard','/kasir'),('kasir','/kasir','/admin/dashboard')]:
            op=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
            code,_,page=request(op,'/login');assert code==200 and b'Fresh Test Coffee' in page
            token=re.search(rb'name="_token"\s+value="([^"]+)"',page);assert token
            code,h,_=request(op,'/login',urllib.parse.urlencode({'_token':token[1].decode(),'email':role+'@example.test','password':password[role]}).encode())
            assert code in (302,303) and urllib.parse.urlparse(h['Location']).path==allowed
            assert request(op,allowed)[0]==200 and request(op,denied)[0]==403
        print(json.dumps({'fresh_docker_install':'PASS','roles':3,'custom_brand':'PASS','csrf':'PASS','public_registration_disabled':True,'real_payment':False}))
    finally:
        # Unique generated project + fresh checkout only; never a global prune.
        run(['down','--volumes','--remove-orphans']);path.unlink(missing_ok=True)
if __name__=='__main__':
    main()
