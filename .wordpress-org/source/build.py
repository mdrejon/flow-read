import re,sys
icon=open('out/icon.svg').read()
inner=re.sub(r'^<svg[^>]*>|</svg>$','',icon.strip())
for f in sys.argv[1:]:
    s=open(f).read().replace('ICON_SVG_INNER',inner)
    open('out/'+f.replace('.html','.built.html'),'w').write(s)
