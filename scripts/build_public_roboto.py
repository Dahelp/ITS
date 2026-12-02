"""Keep the original Roboto outlines/metrics and full-font Unicode fallback."""
import sys, pathlib, json, glob
sys.path[:0]=glob.glob('tmp/font-wheels/fonttools*.whl')+['tmp/font-audit-tool']
from fontTools.ttLib import TTFont
from fontTools import subset
root=pathlib.Path(__file__).resolve().parent.parent
css=[];report=[]
for name,weight in [('Regular',400),('Medium',500),('Bold',700),('Light',300)]:
    source=root/f'public/fonts/Roboto/Roboto-{name}.woff2';original=TTFont(source);cmap=original.getBestCmap()
    codes=sorted(cp for cp in cmap if cp<=0xff or 0x400<=cp<=0x45f or 0x2000<=cp<=0x2bff)
    font=TTFont(source);options=subset.Options();options.layout_features=['*'];options.name_IDs=['*'];options.glyph_names=True
    worker=subset.Subsetter(options=options);worker.populate(unicodes=codes);worker.subset(font);font.flavor='woff2'
    target=root/f'public/fonts/site/roboto-public-{weight}.woff2';font.save(target)
    result=TTFont(target);after=result.getBestCmap()
    for cp in codes:
        a,b=cmap[cp],after[cp]
        if original['hmtx'][a]!=result['hmtx'][b] or original['glyf'][a].getCoordinates(original['glyf'])!=result['glyf'][b].getCoordinates(result['glyf']):raise RuntimeError('Glyph changed')
    ranges='U+0000-00FF,U+0400-045F,U+2000-2BFF'
    css.append(f'@font-face{{font-family:Roboto;font-style:normal;font-weight:{weight};font-display:swap;src:url(/fonts/site/roboto-public-{weight}.woff2) format("woff2");unicode-range:{ranges}}}')
    report.append(dict(weight=weight,before=source.stat().st_size,after=target.stat().st_size,glyphs=len(codes),outlines_and_widths_verified=True))
(root/'public/css/public-roboto.css').write_text('\n'.join(css)+'\n')
(root/'tmp/lcp-public/roboto-build.json').write_text(json.dumps(report,indent=2))
print(report)
font=TTFont(root/'public/adminlte/plugins/fontawesome-free/webfonts/fa-solid-900.woff2');options=subset.Options();worker=subset.Subsetter(options=options);worker.populate(unicodes=[0xf359,0xf35a]);worker.subset(font);font.flavor='woff2';font.save(root/'public/fonts/site/fa-public-arrows.woff2')
with (root/'public/css/public-roboto.css').open('a') as f:
    for family in ['Font Awesome 5 Free','Font Awesome 5 Pro']:
        f.write('@font-face{font-family:"'+family+'";font-style:normal;font-weight:900;font-display:swap;src:url(/fonts/site/fa-public-arrows.woff2) format("woff2");unicode-range:U+F359-F35A}\n')
