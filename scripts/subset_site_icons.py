"""Subset site icons without replacing the original fallback fonts."""
import argparse, hashlib, json, pathlib, sys, glob
# Optional task-local toolchain; normal installations can use pip install fonttools[woff].
sys.path[:0] = glob.glob('tmp/font-wheels/fonttools*.whl') + ['tmp/font-audit-tool']
from fontTools.ttLib import TTFont
from fontTools import subset
parser=argparse.ArgumentParser();parser.add_argument('--source-dir',default='public/adminlte/plugins/fontawesome-free/webfonts');args=parser.parse_args()
root=pathlib.Path(__file__).resolve().parent.parent
requested=set(json.loads((root/'tools/css/icon-codepoints.json').read_text()))
reports=[]
for style,weight,family in [('solid',900,'Font Awesome 5 Free'),('regular',400,'Font Awesome 5 Free'),('brands',400,'Font Awesome 5 Brands')]:
    source=pathlib.Path(args.source_dir)/f'fa-{style}-{weight}.woff2'
    original=TTFont(source); cmap=original.getBestCmap();codes=sorted(requested.intersection(cmap))
    if not codes:raise RuntimeError('No icons for '+style)
    font=TTFont(source);options=subset.Options();options.flavor='woff2';options.name_IDs=['*'];options.name_legacy=True;options.name_languages=['*'];options.glyph_names=True;options.layout_features=['*']
    worker=subset.Subsetter(options=options);worker.populate(unicodes=codes);worker.subset(font)
    target=root/'public/fonts/site'/f'fa-site-{style}.woff2';target.parent.mkdir(parents=True,exist_ok=True);font.flavor='woff2';font.save(target)
    result=TTFont(target);resultmap=result.getBestCmap()
    if set(resultmap)!=set(codes):raise RuntimeError('Cmap drift')
    for cp in codes:
        before=cmap[cp];after=resultmap[cp]
        if original['hmtx'][before]!=result['hmtx'][after]:raise RuntimeError('Width drift')
        a=original['glyf'][before].getCoordinates(original['glyf']);b=result['glyf'][after].getCoordinates(result['glyf'])
        if a!=b:raise RuntimeError('Outline drift')
    for table,fields in [('head',['unitsPerEm']),('hhea',['ascent','descent','lineGap']),('OS/2',['sTypoAscender','sTypoDescender','sTypoLineGap','usWinAscent','usWinDescent'])]:
        if any(getattr(original[table],f)!=getattr(result[table],f) for f in fields):raise RuntimeError('Vertical metrics drift')
    reports.append(dict(style=style,weight=weight,family=family,source_sha256=hashlib.sha256(source.read_bytes()).hexdigest(),file=f'fa-site-{style}.woff2',original_bytes=source.stat().st_size,bytes=target.stat().st_size,codes=codes,verified=True))
(root/'tools/css/icon-subsets.json').write_text(json.dumps(reports,indent=2)+'\n')
print(json.dumps([{k:v for k,v in r.items() if k!='codes'} for r in reports],indent=2))
