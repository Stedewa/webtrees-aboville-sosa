import sys, json, os, asyncio
from playwright.async_api import async_playwright
settings=sys.argv[1]; n=int(sys.argv[2]); out=sys.argv[3]
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--allow-file-access-from-files'])
        pg = await b.new_page(viewport={'width': 1400, 'height': 900})
        errs=[]; pg.on('pageerror', lambda e: errs.append(str(e)))
        html=open('shot.html',encoding='utf-8').read()
        await pg.goto('file://' + os.path.abspath('shot.html'))
        await pg.evaluate(f"localStorage.setItem('saToile', {json.dumps(settings)})")
        await pg.reload(); await pg.wait_for_timeout(300)
        s = await pg.evaluate(f"""(async()=>{{var t=document.querySelector('.sa-toile').saToile; t.N={n}; t.render();
            var bytes=null; var oc=URL.createObjectURL; t.buildPdf({{}}); return t.lastPdf; }})()""")
        open(out,'wb').write(bytes(ord(c)&255 for c in s))
        print('erreurs', errs or 'aucune')
        await b.close()
asyncio.run(main())
