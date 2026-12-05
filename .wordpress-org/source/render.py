import sys, asyncio
from playwright.async_api import async_playwright
# usage: render.py in.(svg|html) out.png W H [scale]
async def main(jobs):
    async with async_playwright() as p:
        b = await p.chromium.launch(executable_path="/usr/bin/google-chrome")
        for src,out,w,h,sc in jobs:
            pg = await b.new_page(viewport={"width":w,"height":h}, device_scale_factor=sc)
            if src.endswith('.svg'):
                svg=open(src).read()
                await pg.set_content(f'<html><body style="margin:0">{svg.replace("<svg ", f"<svg style=\"display:block;width:{w}px;height:{h}px\" ",1)}</body></html>')
            else:
                await pg.goto('file://'+src)
            await pg.wait_for_timeout(300)
            await pg.screenshot(path=out, omit_background=False)
            await pg.close()
        await b.close()
args=sys.argv[1:]
jobs=[]
for i in range(0,len(args),5):
    a=args[i:i+5]; jobs.append((a[0],a[1],int(a[2]),int(a[3]),float(a[4])))
asyncio.run(main(jobs))
