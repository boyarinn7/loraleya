import base64
import json
import os
import re
import subprocess
import sys
from pathlib import Path
from getpass import getpass
from urllib.parse import urlsplit, parse_qs
from email.parser import BytesParser
from email.policy import default
from playwright.sync_api import sync_playwright, expect

BASE = 'https://loraleya.ru/test/'
ORIGIN = 'https://loraleya.ru'
AJAX = BASE + 'wp-admin/admin-ajax.php'
LOGIN = BASE + 'wp-login.php'
VAULT = Path(os.environ['LOCALAPPDATA']) / 'LoraLeyaQA' / 'auth.dpapi'

# Windows DPAPI, CurrentUser. Secrets pass through stdin, not command line.
def dpapi(data, decrypt=False):
    method = 'Unprotect' if decrypt else 'Protect'
    command = ("$ErrorActionPreference='Stop'; Add-Type -AssemblyName System.Security; "
               "$b=[Convert]::FromBase64String([Console]::In.ReadToEnd()); "
               f"$r=[System.Security.Cryptography.ProtectedData]::{method}($b,$null,[System.Security.Cryptography.DataProtectionScope]::CurrentUser); "
               "[Console]::Write([Convert]::ToBase64String($r))")
    p = subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',command],
                       input=base64.b64encode(data), capture_output=True, check=True, timeout=30)
    return base64.b64decode(p.stdout, validate=True)

def save(vault):
    VAULT.parent.mkdir(parents=True, exist_ok=True)
    tmp = VAULT.with_suffix('.tmp')
    tmp.write_bytes(dpapi(json.dumps(vault).encode('utf-8')))
    os.replace(tmp, VAULT)

def credentials():
    if VAULT.exists() and '--reset' not in sys.argv:
        v = json.loads(dpapi(VAULT.read_bytes(), True))
        print('AUTH_VAULT_LOADED', flush=True)
        if '--renew' in sys.argv:
            v['state'] = None
        return v
    return {'username':input('Test site HTTP username: '),
            'password':getpass('Test site HTTP password (hidden): '), 'state':None}

def safe_url(url):
    u = urlsplit(url)
    return (u.scheme == 'https' and u.netloc == 'loraleya.ru' and
            u.path.startswith('/test/') and '%' not in u.path and
            not any(x in u.path for x in ('/../','/./','/wp-admin/','/wp-json/','wp-login.php','wp-cron.php','xmlrpc.php')) and
            not any(k.lower() in ('add-to-cart','remove_item','wc-ajax','action','rest_route','key','pay_for_order','_wpnonce') for k in parse_qs(u.query)))

def cart_request(req):
    if req.method != 'POST' or req.url != AJAX:
        return False
    try:
        raw = req.post_data_buffer or b''
        if len(raw) > 4096:
            return False
        ct = req.headers.get('content-type','')
        if ct.startswith('application/x-www-form-urlencoded'):
            fields = parse_qs(raw.decode('utf-8'), keep_blank_values=True, strict_parsing=True)
        elif ct.startswith('multipart/form-data'):
            msg = BytesParser(policy=default).parsebytes(b'Content-Type: '+ct.encode('ascii')+b'\r\nMIME-Version: 1.0\r\n\r\n'+raw)
            if not msg.is_multipart() or msg.defects:
                return False
            fields = {}
            for part in msg.iter_parts():
                if part.is_multipart() or part.get_filename() is not None:
                    return False
                name = part.get_param('name',header='content-disposition')
                fields.setdefault(name,[]).append(part.get_payload(decode=True).decode('utf-8'))
        else:
            return False
        return (set(fields) == {'action','nonce'} and fields['action'] == ['loraleya_get_cart']
                and len(fields['nonce']) == 1 and bool(re.fullmatch(r'[A-Za-z0-9]{1,64}',fields['nonce'][0])))
    except Exception:
        return False

