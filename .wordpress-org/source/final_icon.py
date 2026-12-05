import sys; sys.path.insert(0,'.')
from icons import svg, OUT
from iconvar import arches
def icon():
    d = arches(96, 170, [(40, 24), (34, -16), (26, 8)])
    return svg(f'''<g stroke-linecap="round" stroke-linejoin="round" fill="none">
  <line x1="64" y1="72" x2="192" y2="72" stroke="url(#paper)" stroke-width="22"/>
  <line x1="64" y1="114" x2="156" y2="114" stroke="url(#paper)" stroke-width="22"/>
  <path d="{d}" stroke="url(#mint)" stroke-width="22"/></g>''')
if __name__=="__main__":
    open(f"{OUT}/icon.svg","w").write(icon())
