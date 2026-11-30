# Vai de 55 na App Store

Dois apps no App Store Connect, com os mesmos identificadores do Android:

| App | Bundle ID | SKU | Nome (até 30) | Subtítulo (até 30) |
|---|---|---|---|---|
| Passageiro | `com.vaide55.passageiro` | `vaide55-passageiro` | Vai de 55 | Viu passar? Só chamar! |
| Motorista | `com.vaide55.motorista` | `vaide55-motorista` | Vai de 55 Motorista | Para quem dirige |

Idioma principal: Português (Brasil). Preço: grátis. Países: Brasil. Categoria: **Viagens** (principal) e **Navegação** (secundária).

## Textos
Descrição: usar `../loja/textos.json` (campo `fullDescription` de cada app).

Palavras-chave (até 100 caracteres):
- Passageiro: `corrida,motorista,carro,transporte,Encantado,Muçum,Roca Sales,Guaporé,viagem,chamar`
- Motorista: `motorista,corrida,ganhos,dirigir,transporte,Encantado,Muçum,Roca Sales,Guaporé`

Texto promocional (até 170):
- Passageiro: `Peça sua corrida em Encantado e região. Veja o valor antes, acompanhe o motorista no mapa e pague por Pix, cartão ou direto.`
- Motorista: `Receba corridas perto de você, veja o valor antes de aceitar e acompanhe seus ganhos.`

URL de suporte: `https://vaide55.com.br/` · Política de privacidade: `https://vaide55.com.br/privacidade/`
Direitos autorais: `2026 <nome do responsável>`

## Privacidade do app (App Privacy)
Rastreamento: **não**. Nenhum dado é usado para publicidade. Todos **vinculados à identidade**, finalidade **funcionalidade do app**:
Nome, e-mail, telefone, endereço físico, localização precisa, identificador do usuário, identificador do aparelho (notificações), histórico de compras (corridas), outras informações financeiras (chave Pix do motorista), conteúdo de suporte. Só no motorista: fotos (CNH) e identificação oficial (CNH, CPF). No passageiro: CPF como identificação.

## Classificação etária
Responder "nenhum" para violência, sexo, drogas, apostas. Sem navegador livre, sem conteúdo gerado por usuários público.

## Informações para a revisão (em inglês)
Contato: nome, telefone e e-mail do responsável.
Login de demonstração: passageiro 51900000001 (código fixo); motorista 51900000011 (senha definida no painel).

Notas, Passageiro:
```
Ride-hailing app for Encantado region, southern Brazil. Rides are real-world transportation services, paid outside Apple In-App Purchase (Pix, card or cash to the driver).
Sign in: tap "Já tenho conta", type the demo phone, tap "Primeiro acesso ou esqueci a senha" and enter the demo code.
Account deletion: tab "Ajuda" > "Excluir minha conta".
To see prices, set the location near Encantado, RS (-29.2369, -51.8697).
```

Notas, Motorista:
```
App for approved drivers. Sign in with the demo phone and password.
Background location: only while the driver is ONLINE (switch on the main screen), to receive nearby ride requests and show the passenger the driver's position. It stops when the driver goes offline or signs out. An in-app disclosure is shown before the system prompt.
Account deletion: "Ajuda e suporte" > "Excluir minha conta".
```

## Capturas de tela
Obrigatórias no tamanho de iPhone 6,9" (1320x2868 ou 1290x2796). Precisam ser do app **no iPhone** (capturas do Android são recusadas): tirar pelo TestFlight nas mesmas telas usadas na Play (início, valor, busca, entrar; motorista: painel, entrar, carteira).

## Compilar e enviar (na nuvem do Expo, sem Mac)
```
cd mobile/passenger   # e mobile/driver
npx eas-cli build --platform ios --profile vaide55
npx eas-cli submit --platform ios --profile vaide55
```
Precisa da chave da API do App Store Connect (arquivo `.p8`, Key ID, Issuer ID) e do Team ID. O arquivo fica **fora do repositório**.
