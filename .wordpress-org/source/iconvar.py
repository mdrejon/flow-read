import sys; sys.path.insert(0,'.')
from icons import svg, OUT
def arches(x0, y, specs):
    d=f"M64,{y} L{x0},{y}"; x=x0
    for L,a in specs:
        k=1.33
        d+=f" C{x+L*0.36:.1f},{y-a*k:.1f} {x+L*0.64:.1f},{y-a*k:.1f} {x+L:.1f},{y}"
        x+=L
    return d
def ic(d, sw=22):
    return svg(f'''<g stroke-linecap="round" stroke-linejoin="round" fill="none">
  <line x1="64" y1="86" x2="192" y2="86" stroke="url(#paper)" stroke-width="{sw}"/>
  <line x1="64" y1="128" x2="152" y2="128" stroke="url(#paper)" stroke-width="{sw}"/>
  <path d="{d}" stroke="url(#mint)" stroke-width="{sw}"/></g>''')
V={
 'v1': arches(100,170,[(46,22),(46,-22)]),
 'v2': arches(96,170,[(40,26),(34,-17),(26,9)]),
 'v3': arches(110,170,[(30,-12),(40,24),(34,-14)]),
}
for k,d in V.items(): open(f"{OUT}/{k}.svg","w").write(ic(d))
