#!/usr/bin/env python3
"""Confere o site de teste (setup.sh) pelo HTTP. Uso: python3 tests/e2e/check.py [http://localhost:8894]"""
import re, sys, urllib.request, urllib.error

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8894').rstrip('/')

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None

opener = urllib.request.build_opener(NoRedirect)
fails = 0

def get(path):
    try:
        r = opener.open(BASE + path)
        return r.status, r.read().decode('utf-8', 'replace'), ''
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace'), e.headers.get('Location', '')

def check(ok, msg):
    global fails
    print(('ok   ' if ok else 'FAIL ') + msg)
    fails += 0 if ok else 1

def find(pattern, body):
    return re.findall(pattern, body, re.S)

def titles(body):
    return [re.sub('<[^>]+>', '', t) for t in find(r'<h2 class="title">(.*?)</h2>', body)]

code, body, _ = get('/')
check(code == 200 and 'lang="pt-BR"' in body, 'home pt em pt-BR')
check('Qualidade desde 1990' in body and 'Leia mais' in body, 'home pt: opção e string do tema em português')
check(f'hreflang="en" href="{BASE}/en/"' in body and f'hreflang="x-default" href="{BASE}/"' in body, 'home pt: hreflang en e x-default')

code, body, _ = get('/en/')
check(code == 200 and 'lang="en-US"' in body, 'home en em en-US')
check('Quality since 1990' in body and 'Read more' in body and 'Test Company' in body, 'home en: opção, .mo do tema e nome do site traduzidos')
check('Welcome' in body, 'home en: conteúdo da tradução')
check(f'href="{BASE}/en/about/"' in body and f'href="{BASE}/en/category/news/"' in body, 'home en: menu com links das traduções')
check(f'action="{BASE}/en/"' in body and f'href="{BASE}/en/privacy-policy/"' in body, 'home en: busca e política no idioma')
check('og:locale" content="en_US"' in body and f'canonical" href="{BASE}/en/"' in body, 'Rank Math: og:locale e canonical do idioma')

code, body, _ = get('/en/about/team/')
check(code == 200 and 'Team' in body and f'hreflang="pt-BR" href="{BASE}/sobre/equipe/"' in body, 'página filha traduzida com hreflang')

code_pt, body_pt, _ = get('/contato/')
code_en, body_en, _ = get('/en/contato/')
check(code_pt == 200 and code_en == 200 and 'Contato' in body_pt and 'Contact' in body_en, 'mesmo slug nos dois idiomas')

code, body, _ = get('/en/blog/')
check(titles(body) == ['Post 2 EN'], f'blog en lista só posts em inglês: {titles(body)}')
check(f'{BASE}/en/blog/page/2/' in body, 'paginação com prefixo')
code, body, _ = get('/blog/')
check(titles(body) == ['Post 1', 'Post 3'], f'blog pt lista só posts em português, com o fixo no topo: {titles(body)}')

code, body, _ = get('/en/category/news/')
check(code == 200 and titles(body) == ['Post 2 EN'] and f'{BASE}/en/category/news/page/2/' in body, f'categoria traduzida: {titles(body)}')
code, body, _ = get('/en/?s=Post')
check(titles(body) == ['Post 2 EN'] and 'Post 3' not in body, f'busca só no idioma: {titles(body)}')

for path, target in (('/pt/sobre/', '/sobre/'), ('/en/sobre/', '/sobre/'), ('/about/', '/en/about/'), ('/en', '/en/')):
    code, _, location = get(path)
    check(code == 301 and location == BASE + target, f'{path} redireciona para {target} ({code} {location})')

code, body, _ = get('/en/feed/')
check(code == 200 and 'Post 2 EN' in body and 'Post 3' not in body, 'feed do idioma')
code, body, _ = get('/category-sitemap.xml')
check(f'{BASE}/en/category/news/' in body and f'{BASE}/category/novidades/' in body, 'sitemap com termos dos dois idiomas')
code, body, _ = get('/page-sitemap.xml')
check(f'{BASE}/en/about/' in body and f'{BASE}/sobre/' in body, 'sitemap com páginas dos dois idiomas')
code, body, _ = get('/wp-json/wp/v2/pages?wpsl_lang=en&_fields=id,wpsl_lang')
check(code == 200 and '"pt"' not in body and '"en"' in body, 'REST com ?wpsl_lang=en')

# Casos da revisão de 0.1.0.
code, body, _ = get('/en/category/marketing/')
code_pt, _, _ = get('/category/marketing/')
check(code == 200 and code_pt == 200, f'termo com o mesmo nome e slug nos dois idiomas ({code_pt}, {code})')
code, _, location = get('/en/category/novidades/')
check(code == 301 and location == BASE + '/category/novidades/', f'termo pt aberto com /en/ redireciona ({code} {location})')
code, body, _ = get('/en/')
check('page_id=' not in body and f'href="{BASE}/servicos/"' in body, 'menu en não aponta para a tradução em rascunho')
code, body, _ = get('/feed/')
check(code == 200 and '<rss' in body, '/feed/ continua sendo o feed (página Feed ficou com outro slug)')
code, _, _ = get('/en/portfolio/')
code_pt, _, _ = get('/portfolio/')
check(code == 200 and code_pt == 200, f'página marcada en depois de salva recupera o slug sem -2 ({code_pt}, {code})')
for path in ('/?s=Conteudo+removido', '/en/?s=Conteudo+removido'):
    code, body, _ = get(path)
    check(titles(body) == [], f'conteúdo de idioma removido fora das listagens ({path}: {titles(body)})')

print(f'\n{fails} falha(s)')
sys.exit(1 if fails else 0)
