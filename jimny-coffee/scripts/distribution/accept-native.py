#!/usr/bin/env python3
"""Linux CI native install with disposable loopback-only MySQL. No existing .env or database."""
import importlib.util, os, secrets, socket, subprocess, sys, time, urllib.request, urllib.error, urllib.parse, http.cookiejar, re, json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('setup_dist',Path(__file__).with_name('setup.py'));setup=importlib.util.module_from_spec(spec);spec.loader.exec_module(setup)

def main():
    import pexpect
    setup.check_environment()
    if any((ROOT/n).exists() for n in ('.env','.env.docker','vendor','node_modules','public/build')):raise RuntimeError('Fresh checkout required')
    unique=secrets.token_hex(8);container='jimny-native-'+unique;db='jimny_'+unique;dbpass=secrets.token_hex(24)
    env=dict(os.environ,MYSQL_DATABASE=db,MYSQL_USER='jimny_app',MYSQL_PASSWORD=dbpass,MYSQL_ROOT_PASSWORD=secrets.token_hex(24))
    server=None;started=False
    def docker(*args,**kw):return subprocess.run(['docker',*args],check=True,timeout=180,**kw)
    try:
        docker('run','-d','--name',container,'-p','127.0.0.1::3306','-e','MYSQL_DATABASE','-e','MYSQL_USER','-e','MYSQL_PASSWORD','-e','MYSQL_ROOT_PASSWORD','mysql:8.0',env=env);started=True
        hostport=docker('port',container,'3306/tcp',capture_output=True,text=True).stdout.strip().splitlines()[0]
        if not hostport.startswith('127.0.0.1:'):raise RuntimeError('Unsafe DB binding')
        port=hostport.rsplit(':',1)[1]
        for i in range(90):
            result=subprocess.run(['docker','exec',container,'sh','-c','MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=TCP -h 127.0.0.1 -u "$MYSQL_USER" -D "$MYSQL_DATABASE" -e "SELECT 1"'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=10)
            if result.returncode==0:break
            time.sleep(2)
        else:raise RuntimeError('Disposable database not ready')
        pw={r:secrets.token_hex(24) for r in ('admin','owner','kasir')}
        child=pexpect.spawn(sys.executable,['scripts/distribution/setup.py','native'],cwd=str(ROOT),encoding='utf-8',timeout=900)
        try:
            for prompt,value in [('Database host','127.0.0.1'),('Database port',port),('Empty database name',db),('Dedicated database username','jimny_app'),('Database password',dbpass)]:
                child.expect_exact(prompt);child.sendline(value)
            for role,password in pw.items():
                child.expect_exact(role+' name');child.sendline('Synthetic '+role)
                child.expect_exact(role+' email');child.sendline(role+'@example.test')
                child.expect_exact(role+' password');child.sendline(password)
                child.expect_exact('Confirm password');child.sendline(password)
            child.expect_exact('Initialize the NEW empty database');child.sendline('yes')
            child.expect_exact('Fresh installation complete');child.expect(pexpect.EOF)
        finally:child.close(force=True)
        if child.exitstatus!=0:raise RuntimeError('Native installer failed')
        # A second run must refuse the existing environment before touching MySQL.
        if subprocess.run([sys.executable,'scripts/distribution/setup.py','native'],cwd=ROOT,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=10).returncode==0:raise RuntimeError('Existing environment accepted')
        with socket.socket() as s:s.bind(('127.0.0.1',0));httpport=s.getsockname()[1]
        path=ROOT/'.env';text=path.read_text();text=re.sub(r'^APP_URL=.*$',f'APP_URL=http://127.0.0.1:{httpport}',text,flags=re.M);text=re.sub(r'^JIMNY_BRAND_NAME=.*$','JIMNY_BRAND_NAME="Fresh Test Coffee"',text,flags=re.M);path.write_text(text,encoding='utf-8')
        server=subprocess.Popen(['php','artisan','serve','--host=127.0.0.1','--port='+str(httpport)],cwd=ROOT,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self,*args,**kwargs):return None
        def req(op,path,data=None):
            try:r=op.open('http://127.0.0.1:'+str(httpport)+path,data=data,timeout=15)
            except urllib.error.HTTPError as e:r=e
            with r:return r.status,r.headers,r.read(2*1024*1024)
        op=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
        for i in range(40):
            try:
                if req(op,'/up')[0]==200:break
            except OSError:pass
            time.sleep(.5)
        else:raise RuntimeError('Native HTTP unavailable')
        assert req(op,'/register')[0] in (404,405)
        assert req(op,'/login',b'email=invalid&password=invalid')[0]==419
        for role,allowed,denied in [('admin','/admin/dashboard','/owner/dashboard'),('owner','/owner/dashboard','/kasir'),('kasir','/kasir','/admin/dashboard')]:
            op=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
            code,_,page=req(op,'/login');assert code==200 and b'Fresh Test Coffee' in page
            token=re.search(rb'name="_token"\s+value="([^"]+)"',page);assert token
            code,h,_=req(op,'/login',urllib.parse.urlencode({'_token':token[1].decode(),'email':role+'@example.test','password':pw[role]}).encode())
            assert code in (302,303) and urllib.parse.urlparse(h['Location']).path==allowed
            assert req(op,allowed)[0]==200 and req(op,denied)[0]==403
        print(json.dumps({'fresh_native_linux':'PASS','roles':3,'custom_brand':'PASS','existing_env_refused':True,'real_payment':False}))
    finally:
        if server:
            server.terminate()
            try:server.wait(timeout=10)
            except subprocess.TimeoutExpired:server.kill();server.wait()
        if started:docker('rm','-f','-v',container)
        # Only the file created by the fresh CI installer, in this disposable checkout.
        (ROOT/'.env').unlink(missing_ok=True)
if __name__=='__main__':main()
