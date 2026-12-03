#!/usr/bin/env python3
"""Export the synthetic demo as one offline HTML file from the local Laravel preview."""
from base64 import b64encode
import json
import mimetypes
from pathlib import Path
import re
import sys
from urllib.request import urlopen

public = Path(__file__).resolve().parents[1] / 'public'
entry = json.loads((public / 'build/manifest.json').read_text())['resources/js/invoiceai/index.jsx']
if entry.get('imports') or entry.get('dynamicImports'):
    raise SystemExit('Offline export expects a standalone JavaScript entry.')
with urlopen('http://127.0.0.1:8124/demo', timeout=5) as response:
    html = response.read().decode('utf-8')
main = re.search(r'<main\b.*?</main>', html, re.S).group(0)
main = re.sub(r'<a class="iai-back"[^>]+>.*?</a>', '', main, count=1)
assert 'data-invoiceai-demo' in main
def data_url(path):
    return 'data:' + (mimetypes.guess_type(path)[0] or 'application/octet-stream') + ';base64,' + b64encode(path.read_bytes()).decode('ascii')
def css_file(path):
    return re.sub(r'url\(["\']?(\.\./fonts/[^"\')]+)["\']?\)',
                  lambda m: 'url("' + data_url((path.parent / m[1]).resolve()) + '")',
                  path.read_text())
css = '\n'.join(css_file(public / p) for p in ['css/obs-base.css', 'css/obs-site.css'] + ['build/' + f for f in entry['css']])
script = (public / 'build' / entry['file']).read_text().replace('</script', '<\\/script')
logo = data_url(public / 'images/invoiceai-mark.svg')
out = f'''<!doctype html>
<html lang="el"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>InvoiceAI · Offline demo</title><style>{css}
.offline-header{{background:white;border-bottom:1px solid #dce7f3;padding:13px 0}} 
.offline-header div{{display:flex;align-items:center;gap:8px;color:#13263e;font-weight:700}}
.offline-header b{{color:#184edd;margin-left:auto;font-size:12px}}
body{{background:#f3f7fd}}</style>
<body class="obs-site invoiceai-v2">
<header class="offline-header"><div class="wrap-wide"><img src="{logo}" width="31" height="31" alt="">InvoiceAI <b>OFFLINE DEMO</b></div></header>
{main}<script type="module">{script}</script>
</body></html>'''
Path(sys.argv[1]).write_text(out, encoding='utf-8')
