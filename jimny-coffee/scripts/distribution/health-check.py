#!/usr/bin/env python3
import argparse, urllib.request, urllib.error
p=argparse.ArgumentParser();p.add_argument('--url',default='http://127.0.0.1:8000');a=p.parse_args()
for route in ('/up','/login'):
    with urllib.request.urlopen(a.url.rstrip('/')+route,timeout=10) as r:
        if r.status!=200:raise RuntimeError('Health check failed')
        print(route,r.status)
