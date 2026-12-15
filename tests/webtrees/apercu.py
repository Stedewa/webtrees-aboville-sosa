"""Assemble le bloc et l'onglet produits par run5.php (side_I60.html, tab_I60.html) en pages HTML
consultables dans Chrome (vertical et horizontal), puis capture d'écran si Chrome est disponible.
Usage : python3 apercu.py [XREF]   (défaut I60)"""
import subprocess, sys, shutil
x = sys.argv[1] if len(sys.argv) > 1 else 'I60'
tab = open(f'tab_{x}.html', encoding='utf-8').read()
side = open(f'side_{x}.html', encoding='utf-8').read()
css = ("body{font-family:sans-serif;font-size:14px;margin:8px}.small{font-size:.85em}.text-muted{color:#6c757d}"
       ".fw-bold{font-weight:bold}.d-block{display:block}.d-flex{display:flex}.flex-grow-1{flex-grow:1}"
       ".list-unstyled{list-style:none;padding-left:0}.badge{background:#6c757d;color:#fff;border-radius:4px;padding:0 5px}"
       "a{color:#0d6efd;text-decoration:none}form{display:inline}button{background:none;border:0}.ps-3{padding-left:1rem}")
for d in ('v', 'h'):
    html = (f"<!doctype html><html><head><meta charset=utf-8><style>{css}</style></head><body>"
            f"<script>localStorage.setItem('saToileDir','{d}')</script>"
            f"<div style='display:flex;gap:14px'><div style='flex:1'>{tab}</div>"
            f"<div style='width:330px;border:1px solid #ccc;padding:8px'>{side}</div></div></body></html>")
    open(f'apercu_{d}.html', 'w', encoding='utf-8').write(html)
    chrome = shutil.which('google-chrome') or shutil.which('chromium')
    if chrome:
        subprocess.run([chrome, '--headless', '--no-sandbox', '--disable-gpu', '--allow-file-access-from-files',
                        '--virtual-time-budget=2500', f'--screenshot=apercu_{d}.png', '--window-size=1350,900',
                        f'file://{__import__("os").path.abspath(f"apercu_{d}.html")}'], stderr=subprocess.DEVNULL)
print('apercu_v.html / apercu_h.html (+ .png si Chrome)')
