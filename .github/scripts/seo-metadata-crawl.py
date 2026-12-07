"""Read-only public metadata audit, seeded from production sitemap/inventory."""
import collections
import concurrent.futures
import html.parser
import json
import pathlib
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

BASE = 'https://its-center.ru'
OUT = pathlib.Path(sys.argv[2])
OUT.mkdir(parents=True, exist_ok=True)
inventory = json.loads(pathlib.Path(sys.argv[1]).read_text(encoding='utf-8-sig'))
ALLOWED = {'category', 'catalog', 'product', 'complete', 'podbor', 'size', 'cross', 'brand', 'disk', 'tipshiny', 'ground', 'rim', 'protector', 'pages', 'news', 'services', 'promo', 'articles', 'contacts', 'contact', 'about', 'delivery', 'payment', 'cooperation', 'privacy', 'policy', 'agreement', 'how-to-buy', 'warranty', 'returns'}


def normalize(value):
    return re.sub(r'\s+', ' ', value).strip()


def safe_url(value, source=BASE):
    url = urllib.parse.urlsplit(urllib.parse.urljoin(source, value))
    path = url.path.rstrip('/') or '/'
    if url.hostname != 'its-center.ru' or url.scheme not in ('http', 'https') or url.query:
        return None
    if path != '/' and path.split('/')[1] not in ALLOWED:
        return None
    return BASE + path


class Page(html.parser.HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.titles, self.h1s, self.descriptions, self.canonicals, self.robots, self.links = [], [], [], [], [], []
        self.active_title = self.active_h1 = False

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'title':
            self.titles.append('')
            self.active_title = True
        if tag == 'h1':
            self.h1s.append('')
            self.active_h1 = True
        if tag == 'meta':
            name = a.get('name', '').lower()
            if name == 'description':
                self.descriptions.append(a.get('content', ''))
            if name in ('robots', 'googlebot', 'yandex'):
                self.robots.append(a.get('content', ''))
        if tag == 'link' and 'canonical' in a.get('rel', '').lower().split():
            self.canonicals.append(a.get('href', ''))
        if tag == 'a' and a.get('href'):
            self.links.append(a['href'])

    def handle_endtag(self, tag):
        if tag == 'title':
            self.active_title = False
        if tag == 'h1':
            self.active_h1 = False

    def handle_data(self, value):
        if self.active_title:
            self.titles[-1] += value
        if self.active_h1:
            self.h1s[-1] += value


def fetch(url):
    result = {'url': url, 'status': 0, 'issues': [], 'warnings': []}
    for attempt in range(2):
        try:
            request = urllib.request.Request(url, headers={'User-Agent': 'ITS-Center read-only SEO metadata audit', 'Accept': 'text/html'})
            with urllib.request.urlopen(request, timeout=35) as response:
                data = response.read(4_000_000)
                result.update(status=response.status, final_url=response.url)
                result['x_robots_tag'] = response.headers.get('X-Robots-Tag', '')
                page = Page()
                page.feed(data.decode('utf-8', errors='replace'))
                for key, values in [('title', page.titles), ('h1', page.h1s), ('description', page.descriptions), ('canonical', page.canonicals)]:
                    result[key] = normalize(values[0]) if values else ''
                    result[key + '_count'] = len(values)
                result['noindex'] = 'noindex' in (','.join(page.robots) + result['x_robots_tag']).lower()
                result['title_length'] = len(result['title'])
                result['description_length'] = len(result['description'])
                for key in ('title', 'description'):
                    if not result[key]:
                        result['issues'].append('missing_' + key)
                    if result[key + '_count'] > 1:
                        result['issues'].append('multiple_' + key)
                    if re.search(r'\{[a-zA-Z_][\w-]*\}', result[key]):
                        result['issues'].append('unresolved_placeholder_' + key)
                if result['title'] and result['title'].casefold() == result['h1'].casefold():
                    result['issues'].append('title_equals_h1')
                if result['description'] and result['description'].casefold() in (result['title'].casefold(), result['h1'].casefold()):
                    result['issues'].append('description_equals_heading')
                if result['title_length'] > 80:
                    result['warnings'].append('title_over_80')
                if result['description_length'] > 200:
                    result['warnings'].append('description_over_200')
                if 0 < result['description_length'] < 70:
                    result['warnings'].append('description_under_70')
                # Keep redirects and canonical alternatives out of indexable duplicate groups.
                canonical = urllib.parse.unquote(result['canonical']).rstrip('/')
                final = urllib.parse.unquote(result['final_url']).rstrip('/')
                result['canonical_alternative'] = bool(canonical and canonical != final)
                links = {u for value in page.links if (u := safe_url(value, result['final_url']))}
                return result, links
        except (urllib.error.URLError, TimeoutError, OSError) as exc:
            result['error'] = str(exc)
            if isinstance(exc, urllib.error.HTTPError):
                result['status'] = exc.code
            if attempt == 0:
                time.sleep(1)
    result['issues'].append('http_error')
    return result, set()


seeds = {u for value in inventory['sitemap_urls'] if (u := safe_url(value))}
tech = inventory.get('technics_urls', [])
# Audit representative equipment pages too; every model is separately checked in the production DB.
tech_samples = tech[:8]
sample_url = BASE + '/technics/mini-pogruzchik-new-holland-l185'
tech_samples = list(dict.fromkeys(tech_samples + [sample_url]))
pending = seeds | set(tech_samples)
seen = set()
results = []
started = time.time()
while pending:
    batch = sorted(pending - seen)
    if not batch:
        break
    seen.update(batch)
    pending = set()
    with concurrent.futures.ThreadPoolExecutor(max_workers=4) as executor:
        for result, links in executor.map(fetch, batch):
            results.append(result)
            pending.update(links - seen)
            if len(results) % 100 == 0:
                print(json.dumps({'checked': len(results), 'known': len(seen), 'seconds': round(time.time() - started)}), flush=True)
    (OUT / 'crawl-progress.json').write_text(json.dumps({'checked': len(results), 'known': len(seen), 'pending': len(pending)}))
    if len(seen) + len(pending) > 25000:
        raise RuntimeError('Unexpected URL count; refusing unbounded crawl')

nontech = [r for r in results if '/technics/' not in r['url']]
indexable = [r for r in nontech if r['status'] == 200 and not r['noindex'] and not r['canonical_alternative']]
duplicates = {}
for field in ('title', 'description'):
    groups = collections.defaultdict(list)
    for r in indexable:
        if r[field]:
            groups[r[field].casefold()].append(r['url'])
    duplicates[field] = [{'value': text, 'urls': urls, 'count': len(urls)} for text, urls in groups.items() if len(urls) > 1]
summary = {'seed_nontechnics_urls': len(seeds), 'crawled_total': len(results), 'nontechnics_pages': len(nontech), 'indexable_nontechnics_pages': len(indexable), 'status_counts': dict(collections.Counter(r['status'] for r in nontech)), 'issue_counts_indexable': dict(collections.Counter(issue for r in indexable for issue in r['issues'])), 'warning_counts_indexable': dict(collections.Counter(issue for r in indexable for issue in r['warnings'])), 'duplicate_title_groups': len(duplicates['title']), 'duplicate_description_groups': len(duplicates['description']), 'elapsed_seconds': round(time.time() - started), 'length_thresholds_are_editorial_warnings': True}
for name, data in [('pages', results), ('duplicates', duplicates), ('summary', summary)]:
    (OUT / (name + '.json')).write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding='utf-8')
print(json.dumps(summary, ensure_ascii=False), flush=True)
if any(r['status'] >= 500 or r['status'] == 0 for r in results):
    print('Audit completed with HTTP failures; see pages.json', flush=True)
