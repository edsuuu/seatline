# Seatline

Reservas e fila de espera para um restaurante. O cliente reserva por um link, quem chega sem reserva acompanha a fila pelo celular, e a recepção toca a noite pela planta do salão. Laravel, Livewire e um banco comum.

<picture>
  <source media="(prefers-color-scheme: light)" srcset="site/media/floor-light.png">
  <img src="site/media/floor-dark.png" alt="Painel do salão: a fila na porta à esquerda, a planta com as mesas acesas e o relógio da noite embaixo">
</picture>

- **A mesma mesa não sai duas vezes.** A garantia é uma chave única no banco (mesa e quarto de hora), não uma consulta antes de gravar. O teste solta 40 processos ao mesmo tempo e confere.
- **A espera é uma faixa**, como "25 a 40 min", calculada das permanências medidas na própria casa. O relatório mostra quantas vezes ela acertou.
- **A noite real cabe nela**: jantar que passa da meia-noite, relógio que muda no horário de verão, grupo que atrasa, mesa que não vira a tempo, mesas juntadas para grupo grande.
- **Quem chama é uma pessoa.** O painel sugere o próximo da fila; nada é chamado sozinho.

| Reservar | Esperar | Ser chamado |
|---|---|---|
| <img src="site/media/booking-dark.png" width="250" alt="Escolha do horário no celular"> | <img src="site/media/queue-waiting-dark.png" width="250" alt="Posição na fila e faixa de espera"> | <img src="site/media/queue-called-dark.png" width="250" alt="Mesa pronta, com os minutos de tolerância"> |

[Vídeo da mesa virando](site/media/turn.webm) · [English](README.en.md)

## Experimentar

Precisa de PHP 8.4 com `pdo_sqlite`, Composer e Node 24.

```bash
git clone https://github.com/edsuuu/seatline.git
cd seatline
composer setup
composer dev
```

`composer setup` cria o `.env`, um banco SQLite e uma casa de exemplo com clientes inventados, e imprime o acesso ao painel. Depois:

- reserva: `http://127.0.0.1:4370/reservar`
- fila: `http://127.0.0.1:4370/fila`
- painel: `http://127.0.0.1:4370/painel`

A casa de exemplo tem o jantar às 20h. Para vê-la cheia a qualquer hora do dia, preencha `SEATLINE_DEMO_START` no `.env` **antes** do `composer setup`; o `.env.example` explica. Em produção essa variável é ignorada.

## Instalar

Num servidor com PHP 8.4 e SQLite, PostgreSQL ou MySQL 8.4:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

No `.env`, mude pelo menos:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://reservas.suacasa.com.br
DB_CONNECTION=pgsql        # e DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp           # e MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS
```

Depois crie as tabelas, a casa e o primeiro gerente:

```bash
php artisan migrate --force
php artisan seatline:install
```

`seatline:install` pergunta o nome da casa, o fuso, o nome, o e-mail e a senha do gerente. A senha não aparece na tela nem no log. O servidor web aponta para a pasta `public/`.

O gerente entra em `/painel` e, nesta ordem, abre o menu da casa, desenha as mesas em **Editar a planta** e cria os turnos em **Ajustes da casa**. Antes disso, `/reservar` diz que a casa ainda não abriu reservas. O código da fila para imprimir está em **Cartaz da porta**.

Outros acessos, senha esquecida e troca de papel: `php artisan seatline:user`. Trocar a senha encerra as sessões abertas daquele acesso: na próxima ação, a tela volta para a entrada.

### Agendador

Sem ele, chamada vencida não devolve a mesa, atraso não vira falta e nenhum e-mail sai. Uma linha no cron do usuário do servidor web:

```cron
* * * * * cd /caminho/do/seatline && php artisan schedule:run >> /dev/null 2>&1
```

O painel avisa se o agendador parar por mais de 3 minutos.

### Atrás de um proxy

Com Nginx, Caddy, Cloudflare ou um balanceador na frente, preencha `TRUSTED_PROXIES` com o endereço dele, ou vários separados por vírgula:

```ini
TRUSTED_PROXIES=10.0.0.5
```

Sem isso, o sistema acha que todos os clientes têm o endereço do proxy, e os limites de tentativa valem para a casa inteira de uma vez. Não use `*` se o servidor também puder ser acessado direto.

### Trocar a `APP_KEY`

Os links de reserva e de fila são cifrados com ela. Ao trocar, guarde a antiga, ou os avisos já marcados não conseguem remontar o link:

```ini
APP_KEY=base64:nova
APP_PREVIOUS_KEYS=base64:antiga
```

### Dados de clientes

Nome, e-mail e telefone são apagados sozinhos depois do prazo dos ajustes, 90 dias se ninguém mudar. As durações ficam, porque alimentam a estimativa de espera. O banco e a `APP_KEY` precisam de cópia de segurança; o Seatline não faz.

## Limites conhecidos

- Uma casa por instalação.
- Aviso só por e-mail e pelo link. Não há WhatsApp nem SMS.
- Sem sinal, pagamento ou taxa de falta.
- Sem lembrete antes da reserva e sem lista de espera para horário lotado.
- Interface só em português do Brasil.
- A planta tem mesas e blocos retangulares com nome. Não tem parede livre.
- As telas se atualizam por consulta: a página do cliente a cada 10 segundos.
- Contra abuso há limites por contato, sessão e endereço, mas não CAPTCHA.
- Senha esquecida se troca no servidor, com `seatline:user`.
- A casa nova começa com uma estimativa inicial. A faixa passa a usar a casa depois de 30 permanências medidas por tamanho de grupo.
- Não foi testado em celular físico, com servidor de e-mail real nem numa casa funcionando.

## Desenvolver

`composer check` roda estilo, análise e testes; `composer race` roda a disputa por mesas. O resto está em [CONTRIBUTING.md](CONTRIBUTING.md), e a arquitetura em [docs/arquitetura.md](docs/arquitetura.md). O que foi conferido, critério por critério, está em [docs/validacao.md](docs/validacao.md).

## Licença

[MIT](LICENSE). A fonte Bodoni Moda é [OFL](site/fonts/OFL.txt) e os ícones são do Lucide, [ISC](site/fonts/LUCIDE-LICENSE.txt).
