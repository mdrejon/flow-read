import math, os
OUT = os.path.dirname(os.path.abspath(__file__)) + "/out"
os.makedirs(OUT, exist_ok=True)

BG = '''<defs>
  <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
    <stop offset="0" stop-color="#5B50F2"/>
    <stop offset="0.55" stop-color="#4C3BD9"/>
    <stop offset="1" stop-color="#3B1F9E"/>
  </linearGradient>
  <radialGradient id="glow" cx="0.22" cy="0.12" r="0.85">
    <stop offset="0" stop-color="#A5B4FC" stop-opacity="0.55"/>
    <stop offset="0.45" stop-color="#818CF8" stop-opacity="0.12"/>
    <stop offset="1" stop-color="#818CF8" stop-opacity="0"/>
  </radialGradient>
  <radialGradient id="vig" cx="0.5" cy="0.5" r="0.75">
    <stop offset="0.6" stop-color="#1E1B4B" stop-opacity="0"/>
    <stop offset="1" stop-color="#1E1B4B" stop-opacity="0.45"/>
  </radialGradient>
  <linearGradient id="mint" gradientUnits="userSpaceOnUse" x1="56" y1="0" x2="208" y2="0">
    <stop offset="0" stop-color="#5EEAD4"/>
    <stop offset="1" stop-color="#67E8F9"/>
  </linearGradient>
  <linearGradient id="paper" gradientUnits="userSpaceOnUse" x1="0" y1="56" x2="0" y2="200">
    <stop offset="0" stop-color="#FFFFFF"/>
    <stop offset="1" stop-color="#E4E7FF"/>
  </linearGradient>
</defs>
<rect width="256" height="256" fill="url(#bg)"/>
<rect width="256" height="256" fill="url(#glow)"/>
<rect width="256" height="256" fill="url(#vig)"/>'''


def wave_path(x0, x1, y, amp_max, cycles, taper_in=0.25):
    """Sine wave from x0 to x1, amplitude eases in then tapers out (a voice settling)."""
    pts = []
    n = 160
    for i in range(n + 1):
        t = i / n
        x = x0 + (x1 - x0) * t
        env = math.sin(math.pi * t) ** 0.9
        yy = y - amp_max * env * math.sin(2 * math.pi * cycles * t)
        pts.append(f"{x:.2f},{yy:.2f}")
    return "M" + " L".join(pts)


def svg(body):
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="256" height="256">{BG}{body}</svg>'


# A — "Flow line": two text lines; the third becomes a voice wave. Read → Listen in one gesture.
def concept_flow():
    w = wave_path(112, 200, 172, 22, 1.5, 0.3)
    body = f'''
<g stroke-linecap="round" fill="none">
  <line x1="64" y1="84" x2="192" y2="84" stroke="url(#paper)" stroke-width="24"/>
  <line x1="64" y1="128" x2="160" y2="128" stroke="url(#paper)" stroke-width="24" opacity="0.92"/>
  <path d="M64,172 L{w[1:]}" stroke="url(#mint)" stroke-width="22" stroke-linejoin="round"/>
</g>'''
    return svg(body)


# B — Open book + progress ring; one page text, one page wave.
def concept_book():
    cx, cy, r = 128, 128, 92
    a0, a1 = -90, -90 + 270
    def pt(a):
        return cx + r * math.cos(math.radians(a)), cy + r * math.sin(math.radians(a))
    x0, y0 = pt(a0); x1, y1 = pt(a1)
    wv = wave_path(140, 178, 128, 14, 1.5, 0.2)
    body = f'''
<circle cx="{cx}" cy="{cy}" r="{r}" fill="none" stroke="#FFFFFF" stroke-opacity="0.14" stroke-width="14"/>
<path d="M{x0:.2f},{y0:.2f} A{r},{r} 0 1 1 {x1:.2f},{y1:.2f}" fill="none" stroke="url(#mint)" stroke-width="14" stroke-linecap="round"/>
<path d="M128,92 C112,82 90,80 70,84 L70,166 C90,162 112,164 128,174 Z" fill="url(#paper)"/>
<path d="M128,92 C144,82 166,80 186,84 L186,166 C166,162 144,164 128,174 Z" fill="url(#paper)" opacity="0.88"/>
<g stroke="#4F46E5" stroke-width="7" stroke-linecap="round">
  <line x1="84" y1="108" x2="114" y2="112"/><line x1="84" y1="126" x2="114" y2="130"/><line x1="84" y1="144" x2="104" y2="147"/>
</g>
<path d="{wv}" fill="none" stroke="#7C3AED" stroke-width="7" stroke-linecap="round"/>'''
    return svg(body)


# C — Monogram F whose arms are a progress bar and a wave.
def concept_f():
    wv = wave_path(140, 196, 132, 16, 1.5, 0.2)
    body = f'''
<g stroke-linecap="round" fill="none">
  <line x1="80" y1="70" x2="80" y2="190" stroke="url(#paper)" stroke-width="32"/>
  <line x1="80" y1="70" x2="188" y2="70" stroke="#FFFFFF" stroke-opacity="0.22" stroke-width="32"/>
  <line x1="80" y1="70" x2="150" y2="70" stroke="url(#paper)" stroke-width="32"/>
  <line x1="80" y1="132" x2="132" y2="132" stroke="url(#mint)" stroke-width="28"/>
  <path d="{wv}" stroke="url(#mint)" stroke-width="16" stroke-linejoin="round"/>
</g>'''
    return svg(body)


if __name__ == "__main__":
    for name, fn in [("concept-a-flowline", concept_flow), ("concept-b-book", concept_book), ("concept-c-monogram", concept_f)]:
        open(f"{OUT}/{name}.svg", "w").write(fn())
    print("ok")


def final_icon(lines_y=(86, 128, 170), sw=22):
    y1, y2, y3 = lines_y
    w = wave_path(104, 196, y3, 19, 2.0, 0)
    body = f'''
<g stroke-linecap="round" stroke-linejoin="round" fill="none">
  <line x1="64" y1="{y1}" x2="192" y2="{y1}" stroke="url(#paper)" stroke-width="{sw}"/>
  <line x1="64" y1="{y2}" x2="152" y2="{y2}" stroke="url(#paper)" stroke-width="{sw}"/>
  <path d="M64,{y3} L{w[1:]}" stroke="url(#mint)" stroke-width="{sw}"/>
</g>'''
    return svg(body)

if __name__ == "__main__":
    open(f"{OUT}/icon-final.svg", "w").write(final_icon())
