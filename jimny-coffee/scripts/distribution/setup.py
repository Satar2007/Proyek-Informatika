#!/usr/bin/env python3
"""Interactive fresh installation. Never imports an existing installation's .env."""
import argparse, base64, getpass, os, re, secrets, shutil, subprocess, sys
from pathlib import Path
ROOT = Path(__file__).resolve().parents[2]

def run(args):
    executable = shutil.which(args[0])
    if not executable:
        raise RuntimeError('Missing required tool: '+args[0])
    # On Windows npm/composer wrappers are .cmd/.bat. Arguments below are fixed.
    if os.name == 'nt' and executable.lower().endswith(('.cmd','.bat')):
        args = ['cmd.exe','/d','/c',executable,*args[1:]]
    else:
        args = [executable,*args[1:]]
    subprocess.run(args, cwd=ROOT, check=True)

def check_environment():
    prefixes=('APP_', 'DB_', 'MIDTRANS_', 'JIMNY_', 'SESSION_', 'CACHE_', 'QUEUE_', 'LOG_', 'FILESYSTEM_', 'MAIL_', 'REDIS_', 'AWS_', 'VITE_', 'COMPOSE_', 'MYSQL_')
    if any(k.upper().startswith(prefixes) for k in os.environ):
        raise RuntimeError('Inherited application/compose environment variables detected. Use a clean terminal.')

def write_new(path, content):
    fd = os.open(path, os.O_WRONLY|os.O_CREAT|os.O_EXCL, 0o600)
    with os.fdopen(fd,'w',encoding='utf-8',newline='\n') as stream: stream.write(content)

def value(prompt, pattern, default=None):
    s=input(prompt+(' ['+default+']' if default else '')+': ').strip() or default or ''
    if not re.fullmatch(pattern,s): raise RuntimeError('Invalid value: '+prompt)
    return s

def key(): return 'base64:'+base64.b64encode(secrets.token_bytes(32)).decode()

def native():
    if any((ROOT/n).exists() for n in ('.env','bootstrap/cache/config.php')):
        raise RuntimeError('Existing .env or config cache. Fresh-only installer refused.')
    for tool in ('php','composer','node','npm'):
        if not shutil.which(tool): raise RuntimeError('Missing '+tool)
    print('Create an EMPTY jimny_* database and a dedicated MySQL user before continuing.')
    host=value('Database host',r'[a-zA-Z0-9.\-]+','127.0.0.1')
    port=value('Database port',r'[0-9]{1,5}','3306')
    if not 1<=int(port)<=65535: raise RuntimeError('Invalid port')
    db=value('Empty database name',r'jimny_[a-z0-9_]{1,50}')
    user=value('Dedicated database username',r'[a-zA-Z0-9_]{1,32}')
    if user.lower()=='root': raise RuntimeError('Root database user refused')
    password=getpass.getpass('Database password (use 20+ random letters/digits/_/-): ')
    if not re.fullmatch(r'[A-Za-z0-9_-]{20,128}',password): raise RuntimeError('Use a dedicated strong URL-safe database password')
    config={'APP_NAME':'JIMNY','APP_ENV':'local','APP_DEBUG':'false','APP_KEY':key(),'APP_URL':'http://127.0.0.1:8000','DB_CONNECTION':'mysql','DB_HOST':host,'DB_PORT':port,'DB_DATABASE':db,'DB_USERNAME':user,'DB_PASSWORD':password,'SESSION_SECURE_COOKIE':'false','MIDTRANS_IS_PRODUCTION':'false','MIDTRANS_SERVER_KEY':'','MIDTRANS_CLIENT_KEY':'','MIDTRANS_SIGNATURE_SECRET_KEY':'','JIMNY_SEED_DEFAULT_USERS':'false'}
    content=(ROOT/'.env.example').read_text(encoding='utf-8-sig')
    for k,v in config.items():
        content,n=re.subn(r'^'+re.escape(k)+r'=.*$',lambda _:k+'='+v,content,flags=re.M)
        if not n: content+='\n'+k+'='+v+'\n'
    write_new(ROOT/'.env',content)
    run(['composer','install','--no-interaction','--prefer-dist'])
    run(['composer','check-platform-reqs'])
    run(['npm','ci','--ignore-scripts','--no-audit','--no-fund'])
    run(['npm','run','build'])
    run(['php','artisan','jimny:install-fresh'])
    run(['php','artisan','storage:link'])
    print('Start: php artisan serve --host=127.0.0.1 --port=8000')

def docker_env(path):
    if path.exists(): raise RuntimeError('Existing Docker environment. Fresh-only installer refused.')
    suffix=secrets.token_hex(5)
    write_new(path,'\n'.join(['COMPOSE_PROJECT_NAME=jimny_'+suffix,'JIMNY_HTTP_PORT=8080','APP_KEY='+key(),'DB_DATABASE=jimny_'+suffix,'DB_USERNAME=jimny_app','DB_PASSWORD='+secrets.token_urlsafe(32),'MYSQL_ROOT_PASSWORD='+secrets.token_urlsafe(32)])+'\n')

def docker():
    if not shutil.which('docker'):
        raise RuntimeError('Missing Docker CLI')
    run(['docker','compose','version'])
    docker_env(ROOT/'.env.docker')
    base=['docker','compose','--env-file','.env.docker']
    run(base+['build'])
    run(base+['up','-d','db','--wait'])
    run(base+['run','--rm','app','php','artisan','jimny:install-fresh'])
    run(base+['up','-d','--wait'])
    print('Open http://127.0.0.1:8080/login; keep .env.docker private.')

if __name__=='__main__':
    parser=argparse.ArgumentParser();parser.add_argument('mode',choices=['native','docker','docker-env']);args=parser.parse_args()
    try:
        check_environment()
        if args.mode=='native': native()
        elif args.mode=='docker': docker()
        else: docker_env(ROOT/'.env.docker')
    except (RuntimeError, OSError, subprocess.CalledProcessError) as exc:
        print('STOP: '+str(exc),file=sys.stderr);sys.exit(2)
