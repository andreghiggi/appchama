"""Gera backlog.php a partir de backlog.md. Uso: py backlog/gen.py (precisa: pip install markdown)."""
import os, markdown
aqui = os.path.dirname(os.path.abspath(__file__))
corpo = markdown.markdown(open(os.path.join(aqui, 'backlog.md'), encoding='utf-8').read(), extensions=['tables'])
corpo = corpo.replace('<table>', '<div class="wrap"><table>').replace('</table>', '</table></div>')
anexo = ''
ap = os.path.join(aqui, 'anexo_historico.html')
if os.path.exists(ap):
    anexo = open(ap, encoding='utf-8').read()
html = '''<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Vai de 55 — Backlog</title>
<style>
:root{--ink:#111;--bg:#fff;--mut:#555;--line:#e3e3e3;--amber:#FCD200;--soft:#fafafa}
@media(prefers-color-scheme:dark){:root{--ink:#eee;--bg:#161616;--mut:#aaa;--line:#333;--soft:#1e1e1e}}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
header{background:#111;border-bottom:4px solid var(--amber);padding:14px 16px}
header b{color:var(--amber);font-size:18px}
main{max-width:960px;margin:0 auto;padding:8px 16px 48px}
h1{font-size:1.7rem;margin:1.2rem 0 .4rem}h2{margin-top:2.2rem;border-bottom:2px solid var(--amber);padding-bottom:4px}h3{margin-top:1.6rem}
.wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;font-size:.92rem;margin:.8rem 0}
th,td{border:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top}th{background:var(--soft)}
em{color:var(--mut)}
</style></head><body>
<header><b>Vai de 55</b></header><main>
''' + corpo + '\n' + anexo + '\n</main></body></html>\n'
open(os.path.join(aqui, 'backlog.php'), 'w', encoding='utf-8').write(html)
print('backlog.php gerado', len(html))
