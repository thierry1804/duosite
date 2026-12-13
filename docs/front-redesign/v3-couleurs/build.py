"""Assemble les pages des maquettes : en-tête HTML commun + corps. Usage : python build.py"""
from pathlib import Path

ROOT = Path(__file__).parent
SHELL = """<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title} : Duo Import MDG (maquette)</title>
<link href="https://api.fontshare.com/v2/css?f[]=switzer@400,500,600,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="ui.css">
<link rel="stylesheet" href="premium.css">
<script src="https://unpkg.com/lucide@0.468.0"></script>
</head>
<body {attrs}>
{body}
<script src="ui.js"></script>
</body>
</html>
"""

for src in sorted((ROOT / "src").glob("*.html")):
    first, body = src.read_text(encoding="utf-8").split("\n", 1)
    # 1re ligne du fichier source : <!--Titre|attributs du body-->
    title, attrs = first.removeprefix("<!--").removesuffix("-->").split("|")
    (ROOT / src.name).write_text(SHELL.format(title=title, attrs=attrs, body=body), encoding="utf-8", newline="\n")
    print(src.name)
