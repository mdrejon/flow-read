import math, asyncio, os, sys
sys.path.insert(0,'.')
from icons import BG
from playwright.async_api import async_playwright
OUT='out/iconanim'; os.makedirs(OUT,exist_ok=True)
def ease(t): t=max(0,min(1,t)); return 4*t*t*t if t<.5 else 1-(-2*t+2)**3/2
def wave(ph, amp=1.0, reveal=1.0):
    pts=["M64,170","L96,170"]
    for i in range(0,101):
        u=i/100; x=96+100*u
        sm=min(1,u/.12); env=sm*sm*(3-2*sm)*(1-u)**0.8
        y=170-27*amp*env*math.sin(2*math.pi*1.45*u-ph)
        pts.append(f"L{x:.2f},{y:.2f}")
    return " ".join(pts)
def frame(l1,l2,l3,ph,amp=1,op=1):
    def ln(y,x2,p): return '' if p<=0 else f'<line x1="64" y1="{y}" x2="{64+(x2-64)*p:.2f}" y2="{y}" stroke="url(#paper)" stroke-width="22"/>'
    w='' if l3<=0 else f'<path d="{wave(ph,amp)}" pathLength="1" stroke-dasharray="{l3:.4f} 2" stroke="url(#mint)" stroke-width="22"/>'
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="512" height="512" style="display:block">{BG}<g opacity="{op:.3f}" stroke-linecap="round" stroke-linejoin="round" fill="none">{ln(72,192,l1)}{ln(114,156,l2)}{w}</g></svg>'
async def main():
    fps=30
    async with async_playwright() as p:
        b=await p.chromium.launch(executable_path="/usr/bin/google-chrome")
        pg=await b.new_page(viewport={"width":512,"height":512})
        async def shot(svg,path):
            await pg.set_content(f'<html><body style="margin:0">{svg}</body></html>')
            await pg.screenshot(path=path)
        # 1) intro: draw-in → wave flows → hold → soft fade, 4s
        N=int(4.0*fps)
        os.makedirs(f'{OUT}/intro',exist_ok=True)
        for i in range(N):
            s=i/fps
            l1=ease(s/0.5); l2=ease((s-.2)/0.5); l3=ease((s-.45)/0.8)
            flow=max(0,min(1,(s-.9)/2.0))
            ph=-2*math.pi*2*ease(flow)            # two full ripples, ends at rest shape
            op=1-ease((s-3.65)/0.35)
            await shot(frame(l1,l2,l3,ph,1,op),f'{OUT}/intro/f{i:04d}.png')
        # 2) seamless loop: static lines, wave flows forever, 2s
        M=int(2.0*fps); os.makedirs(f'{OUT}/loop',exist_ok=True)
        for i in range(M):
            ph=-2*math.pi*i/M
            amp=1+0.12*math.sin(2*math.pi*i/M)
            await shot(frame(1,1,1,ph,amp),f'{OUT}/loop/f{i:04d}.png')
        await b.close()
asyncio.run(main())
