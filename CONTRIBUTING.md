# Contribuir

Uma primeira tarefa pequena está em [docs/first-issues.md](docs/first-issues.md). Para mudança grande, abra uma issue antes: evita trabalho jogado fora.

## Preparar

```bash
composer setup
composer dev
```

A casa de exemplo abre em `http://127.0.0.1:4370`. O acesso ao painel aparece no fim do `composer setup`.

## Conferir

| Comando | O que faz |
|---|---|
| `composer check` | estilo, análise estática e testes |
| `composer race` | 40 processos disputando as mesmas mesas ao mesmo tempo |
| `composer check:pg` e `composer race:pg` | o mesmo num PostgreSQL já ligado em `127.0.0.1` |
| `php artisan seatline:wait-benchmark` | mede a estimativa de espera em noites simuladas |
| `npm run e2e` | todas as telas em Chromium, Firefox e WebKit; pede `npx playwright install` antes |
| `php artisan seatline:verify-release` | licença, workflows, dado pessoal e a página do projeto |

O CI roda tudo isso, também em MySQL.

## Regras do código

- Código, classe e coluna em inglês. Texto de tela, comentário e documentação em português.
- `declare(strict_types=1)` em todo arquivo e classe `final`.
- Escrita em mesa passa por `TableHoldService`. A garantia de que uma mesa não sai duas vezes é a chave única de `table_slots`, nunca uma consulta antes de gravar.
- Horário é guardado em UTC e convertido por `SlotClock`. Conta de hora local em outro lugar erra na noite em que o relógio muda.
- Nome, e-mail e telefone de cliente nunca vão para o log.
- Nada de script ou estilo inline: a CSP recusa.
- Tela nova entra em `e2e/support/screens.ts`; um teste cobra.
- Dependência nova precisa de motivo na descrição do PR.

A arquitetura e o motivo de cada escolha estão em [docs/arquitetura.md](docs/arquitetura.md).

## Mandar

Um commit por assunto, uma linha, com tipo: `fix: mostra o telefone depois do prazo`. No PR, diga o que mudou e como conferiu.
