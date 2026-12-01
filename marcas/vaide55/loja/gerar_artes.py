"""Gera o ícone 512x512 e a imagem de destaque 1024x500 da Google Play a partir da identidade da marca.
Uso: python gerar_artes.py
"""
import os

from PIL import Image, ImageDraw, ImageFont

AQUI = os.path.dirname(os.path.abspath(__file__))
ASSETS = os.path.join(AQUI, '..', 'assets')
PRETO = (17, 17, 17)
AMARELO = (252, 210, 0)
BRANCO = (255, 255, 255)


def fonte(tam):
    return ImageFont.truetype(r'C:\Windows\Fonts\segoeuib.ttf', tam)


# A loja aplica o próprio recorte arredondado: o ícone enviado precisa ser quadrado, sem cantos transparentes.
icone = Image.open(os.path.join(ASSETS, 'icone.png')).convert('RGBA').resize((512, 512), Image.LANCZOS)
fundo = Image.new('RGBA', (512, 512), PRETO + (255,))
fundo.alpha_composite(icone)
fundo.convert('RGB').save(os.path.join(AQUI, 'icone-512.png'))

logo = Image.open(os.path.join(ASSETS, 'logo-amarela-original-transparente.png')).convert('RGBA')
logo = logo.crop(logo.getbbox())

for pasta, linhas in {
    'passageiro': ['Viu passar?', 'Só chamar!'],
    'motorista': ['Para quem', 'dirige'],
}.items():
    img = Image.new('RGB', (1024, 500), PRETO)
    d = ImageDraw.Draw(img)
    # faixas amarelas discretas, no mesmo sentido das linhas do logo
    d.polygon([(0, 452), (1024, 400), (1024, 430), (0, 482)], fill=AMARELO)
    larg = 520
    alt = round(logo.height * larg / logo.width)
    l = logo.resize((larg, alt), Image.LANCZOS)
    img.paste(l, (40, (420 - alt) // 2 + 6), l)
    y = 128
    for i, texto in enumerate(linhas):
        d.text((605, y), texto, font=fonte(62), fill=BRANCO if i == 0 else AMARELO)
        y += 80
    if pasta == 'motorista':
        d.rounded_rectangle((608, 308, 892, 362), radius=10, fill=AMARELO)
        d.text((750, 335), 'MOTORISTA', font=fonte(34), fill=PRETO, anchor='mm')
    os.makedirs(os.path.join(AQUI, pasta), exist_ok=True)
    img.save(os.path.join(AQUI, pasta, 'destaque-1024x500.png'))
print('ok')
