"""Captures de la Toile (tab_X.html + side_X.html) dans Chrome sans interface.
Usage : python3 shot.py SORTIE.png '{"rot":0,...}' [N] [js supplémentaire]"""
import sys, json, os, asyncio
from playwright.async_api import async_playwright
out, settings = sys.argv[1], sys.argv[2]
n = int(sys.argv[3]) if len(sys.argv) > 3 else 1
extra = sys.argv[4] if len(sys.argv) > 4 else ''
X = os.environ.get('X','X')
tab = open(f'tab_{X}.html', encoding='utf-8').read(); side = open(f'side_{X}.html', encoding='utf-8').read()
css = ("body{font-family:sans-serif;font-size:14px;margin:8px}.small{font-size:.85em}.text-muted{color:#6c757d}.fw-bold{font-weight:bold}"
       ".d-block{display:block}.d-flex{display:flex}.flex-grow-1{flex-grow:1}.list-unstyled{list-style:none;padding-left:0}"
       ".badge{background:#6c757d;color:#fff;border-radius:4px;padding:0 5px}.bg-light{background:#eee!important;color:#666}a{color:#0d6efd;text-decoration:none}"
       "form{display:inline}button{background:none;border:0}.ps-3{padding-left:1rem}.border-bottom{border-bottom:1px solid #ddd}.text-danger{color:#c00}")
html = (f"<!doctype html><html><head><meta charset=utf-8><style>{css}</style></head><body>"
        f"<script>localStorage.setItem('saToile', {json.dumps(settings)});</script>"
        f"<div style='display:flex;gap:14px'><div style='flex:1'>{tab}</div><div style='width:330px;border:1px solid #ccc;padding:8px'>{side}</div></div></body></html>")
open('shot.html', 'w', encoding='utf-8').write(html)
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--allow-file-access-from-files'])
        pg = await b.new_page(viewport={'width': 1400, 'height': 900})
        errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.on('console', lambda m: errs.append('console: ' + m.text) if m.type == 'error' else None)
        await pg.goto('file://' + os.path.abspath('shot.html'))
        await pg.wait_for_timeout(300)
        if n > 1:
            await pg.evaluate(f"(()=>{{var r=document.querySelector('.sa-range'); r.value={n}; r.dispatchEvent(new Event('input'));}})()")
        if extra:
            await pg.evaluate(extra)
        await pg.wait_for_timeout(400)
        await pg.screenshot(path=out)
        print('erreurs:', errs or 'aucune')
        await b.close()
asyncio.run(main())
