# MS Barbearia

> Sistema web full stack em PHP/MySQL para clientes, agenda, preços e operação administrativa de uma barbearia.

**Aplicação publicada:** https://ms-barbearia.onrender.com  
**Área administrativa:** https://ms-barbearia.onrender.com/admin/login.php  
**MS Store:** https://ms-barbearia.onrender.com/produtos.php  
**Código correspondente à produção:** [branch deploy/render-free-2026](https://github.com/Vinicius-Calegari/MS--Barberaria/tree/deploy/render-free-2026).

![PHP](https://img.shields.io/badge/PHP-8%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-PDO-4479A1?logo=mysql&logoColor=white)
![CI](https://img.shields.io/github/actions/workflow/status/Vinicius-Calegari/MS--Barberaria/php-quality.yml?label=PHP%20syntax)

## Visão geral

A MS Barbearia deixou de ser apenas um formulário de agendamento. O sistema agora possui duas experiências separadas:

- **área do cliente:** cadastro, login, consulta de horários, reserva, acompanhamento e cancelamento;
- **painel administrativo:** agenda, confirmação, comparecimento/falta, gestão de preços, clientes e métricas operacionais.

## Arquitetura

```text
Cliente / Admin
      │
      ▼
PHP + sessão segura + CSRF
      │
      ├── área do cliente
      ├── painel administrativo
      ├── catálogo de serviços
      └── regras de agenda
      │
      ▼
PDO / prepared statements
      │
      ▼
MySQL
  ├── usuarios
  ├── servicos
  └── agendamentos
```

## Funcionalidades

### Cliente

- cadastro e autenticação;
- consulta de horários realmente disponíveis;
- criação de reserva;
- cancelamento pelo próprio cliente;
- acompanhamento de reservas futuras;
- preços carregados diretamente do catálogo vigente.

### Administração

- login administrativo separado;
- dashboard com atendimentos, pendências e clientes;
- confirmação e cancelamento de reservas;
- marcação de **compareceu** ou **faltou** após o horário agendado;
- correção do registro de comparecimento;
- gestão de preços sem editar código;
- receita prevista e receita realizada;
- busca e filtros da agenda;
- lista de clientes recentes.

## Preços históricos

Cada agendamento salva `preco_cobrado` no momento da reserva.

Isso significa que alterar o preço de um serviço no painel:

- atualiza o site e novas reservas;
- **não altera o valor histórico de reservas antigas**.

Essa separação evita relatórios financeiros incorretos.

## Cupons e BarberCoins

**Cupons** (admin → Cupons): desconto em porcentagem ou valor fixo, válido para serviços, loja ou os dois, com validade, limite de usos e opção de uma vez por cliente. O cliente digita o código ao marcar o horário ou no carrinho. O uso é contado a partir das reservas e pedidos não cancelados, então cancelar devolve o uso.

**BarberCoins** (admin → BarberCoins): pontos de fidelidade guardados no banco (não é uma criptomoeda de blockchain).

- O cliente ganha moedas quando o admin marca "Veio" na agenda; desfazer a presença retira as moedas.
- Cada serviço tem quanto **rende** e quanto **custa** em moedas; cada produto tem quanto **custa**. Tudo editável no painel.
- Serviços são pagos com moedas na hora de marcar; produtos são trocados em `barbercoins.php` e retirados na barbearia (o estoque é separado na troca).
- O saldo é a soma do extrato (`ms_barbercoins_mov`); cancelamentos apagam o lançamento correspondente.

O banco é atualizado sozinho na primeira conexão após o deploy (`config/schema.php`): só cria tabelas e colunas que faltam, sem apagar dados.


## Fotos e endereço

No painel, **Fotos e endereço** (`admin/site.php`) troca:

- as 3 fotos do topo da página inicial, as fotos das telas de entrar e criar conta, e a foto de cada serviço;
- o endereço (rua e número, bairro, cidade, estado, CEP), que aparece no topo da página inicial, em "Como chegar", no rodapé, no mapa e nos títulos do site.

As fotos ficam no banco (`ms_imagens`) e são servidas por `imagem.php`. O navegador reduz a foto (lado maior de 1800 px) antes de enviar. "Voltar à original" apaga a foto trocada e o site volta a usar o arquivo de `img/`.


## Bloquear horários

No painel, **Bloquear horários** (`admin/bloqueios.php`) fecha um dia inteiro ou só parte dele (por exemplo, sexta a partir das 18h). Os horários bloqueados aparecem como indisponíveis no agendamento e somem de "hoje ainda tem horário"; o envio direto do formulário também é recusado. Se alguém já tinha marcado no horário bloqueado, a tela avisa e mostra o contato para a barbearia avisar o cliente. Os bloqueios ficam na tabela `ms_bloqueios`, criada sozinha no deploy.


## Funcionamento, duração, lembretes e sistema

- **Funcionamento** (`admin/funcionamento.php`): dias da semana, horário de abrir e fechar, intervalo entre horários (30 min ou 1 h) e o WhatsApp do site. O texto da página inicial, os botões de WhatsApp e a agenda usam esses valores (tabela `ms_config`). Dias fechados ficam indisponíveis para agendar.
- **Duração**: cada serviço ocupa o tempo cadastrado em *Serviços e preços*. Um horário só aparece livre se o serviço cabe antes do próximo cliente, de um bloqueio e do fechamento. O agendamento confere de novo dentro de uma transação, travando o dia (`ms_dia_lock`), para duas pessoas não reservarem horários que se sobrepõem. Reabrir um agendamento cancelado também confere se o horário continua livre.
- **Lembretes** (`admin/lembretes.php`): lista os horários de hoje, amanhã ou dos próximos 7 dias, e o botão abre o WhatsApp do cliente com a mensagem pronta. Fica registrado quando o lembrete foi enviado (`agendamentos.lembrete_em`).
- **E-mails do agendamento** (`config/booking-mail.php`): o cliente recebe e-mail quando reserva, quando a barbearia confirma ou cancela no painel e, automaticamente, um lembrete até 24 horas antes do horário. O lembrete sai na visita do vigia ao `/health.php` (no máximo uma rodada a cada 4 minutos) e fica registrado em `agendamentos.email_lembrete_em`. Quem reserva para as próximas 24 horas não recebe lembrete, porque o e-mail da reserva já faz esse papel. Um e-mail que falha nunca impede o agendamento: só vai para o log.
- **Google**: `robots.txt` e `sitemap.xml` (início, loja e BarberCoins) usam o endereço do Render; se o site ganhar domínio próprio, troque o endereço nos dois arquivos. A página inicial também tem os dados da barbearia em schema.org (`HairSalon`), e todas as páginas têm a prévia para WhatsApp (`img/og-ms-barbearia.jpg`).
- **Sistema** (`admin/sistema.php`): saúde do banco, se o vigia está funcionando e download de planilhas (CSV) de clientes, agendamentos e pedidos. Os downloads exigem login de admin e token CSRF, e a planilha de clientes não tem senhas.
- **Site acordado**: `.github/workflows/keep-alive.yml` visita `/health.php` a cada 5 minutos para o plano gratuito do Render não dormir. O GitHub só roda tarefas agendadas que estão na branch padrão (`master`), então o arquivo precisa estar lá. O `health.php` guarda o horário da última visita, que a tela *Sistema* mostra.

## Comparecimento

O status operacional da reserva e o comparecimento são campos diferentes:

```text
status: pendente | confirmado | cancelado
comparecimento: aguardando | compareceu | faltou
```

A presença só pode ser registrada depois do horário marcado e reservas canceladas não aceitam registro de comparecimento.

## Banco de dados

O schema versionado está em [`database/schema.sql`](database/schema.sql) e a migration idempotente em [`database/migrate.php`](database/migrate.php).

A tabela `agendamentos` possui restrição única em `(barbeiro, data_agendamento)`, impedindo duas reservas simultâneas no mesmo slot mesmo quando as requisições chegam praticamente juntas.

## Segurança

- `password_hash` / `password_verify`;
- PDO com prepared statements;
- CSRF nas operações mutáveis;
- sessão regenerada após autenticação;
- cookies `HttpOnly`, `SameSite=Lax` e `Secure` sob HTTPS;
- credenciais administrativas somente por variáveis de ambiente;
- senha administrativa não versionada em texto claro;
- validação server-side;
- mensagem genérica para credenciais inválidas;
- erros internos registrados sem expor stack trace.

## Variáveis de ambiente

```env
DB_HOST=localhost
DB_PORT=3306
DB_NAME=ms_barbearia
DB_USER=root
DB_PASSWORD=

ADMIN_USER=admin
ADMIN_PASSWORD_SHA256=<hash sha256 da senha>

# Recuperação de senha por e-mail (Brevo)
BREVO_API_KEY=<chave da API do Brevo>
MAIL_FROM=<e-mail remetente verificado no Brevo>
MAIL_FROM_NAME=MS Barbearia
APP_URL=https://ms-barbearia.onrender.com
```

## Recuperação de senha

Em "Entrar", o link **Esqueci minha senha** (`esqueci_senha.php`) pede o e-mail do cadastro e manda um link para criar uma senha nova (`redefinir_senha.php`). O link vale por 60 minutos e só funciona uma vez. Ao salvar a senha nova, a pessoa já entra na conta e os outros links abertos dela deixam de valer. A tela responde igual quando o e-mail não tem cadastro, cada conta recebe no máximo 3 links a cada 15 minutos e cada conexão pode fazer até 10 pedidos por hora. O banco guarda só o SHA-256 do código do link, na tabela `ms_senha_resets` (criada sozinha no deploy).

O e-mail sai pela API HTTP do Brevo (`config/mailer.php`), porque o plano gratuito do Render bloqueia SMTP. Para ligar:

1. Crie uma conta gratuita em brevo.com (300 e-mails por dia).
2. Em **Senders, Domains & Dedicated IPs → Senders**, cadastre o e-mail que vai aparecer como remetente e confirme pelo e-mail que o Brevo envia.
3. Em **SMTP & API → API Keys**, gere uma chave.
4. No Render, em **Environment**, crie `BREVO_API_KEY`, `MAIL_FROM` (o remetente do passo 2) e `APP_URL`.

Sem `BREVO_API_KEY`, o site em produção mostra a mesma tela de confirmação, mas não envia nada (fica registrado no log). No computador local, o e-mail é salvo como HTML na pasta temporária do sistema, em `ms-barbearia-emails`.

## Executar localmente

```bash
git clone https://github.com/Vinicius-Calegari/MS--Barberaria.git
cd MS--Barberaria
php database/migrate.php
php -S localhost:8080
```

Requisitos: PHP 8+, `pdo_mysql` e MySQL/MariaDB.

## Produção

O deploy **atual** usa **PHP 8.4 + Apache no Render (Docker)**, conectado por TLS ao **TiDB Cloud Starter** (compatível com MySQL, plano gratuito). O banco saiu do Aiven em dezembro de 2026, porque o MySQL gratuito de lá foi descontinuado. Um workflow de keep-alive chama `/health.php` de hora em hora para o serviço gratuito do Render não ficar parado. O código em produção está na branch `deploy/render-free-2026`. O sistema mantém as áreas do cliente, administração, MS Store, estoque, pedidos e financeiro.

As migrações do banco são feitas de forma controlada, preservando os dados anteriores; a aplicação no Render não deve recriar ou sobrescrever a base. O Dockerfile e a configuração de produção estão na branch de deploy. A branch `master` conserva o histórico/base original do projeto.

## Qualidade

`.github/workflows/php-quality.yml` valida a sintaxe dos arquivos PHP em cada push e pull request.

## Estrutura principal

```text
admin/
├── _auth.php
├── login.php
├── index.php
├── action.php
└── service_action.php

config/
├── loyalty.php       # regras de cupons e BarberCoins
├── schema.php        # atualização automática do banco
├── database.php
├── security.php
├── services.php
└── site-layout.php   # cabeçalho, rodapé e <head> das páginas públicas

css/site.css          # visual das páginas públicas (tema claro e escuro)
js/site.js            # tema, menu no celular e horários livres

database/
├── migrate.php
└── schema.sql

agendamento.php
horarios.php          # JSON de horários livres (?proximo=1 ou ?data=AAAA-MM-DD)
cancelar_agendamento.php
index.php
login.php
cadastro.php
```

## Roadmap

- [x] agenda integral no MySQL
- [x] proteção CSRF
- [x] bloqueio de dupla reserva
- [x] painel administrativo
- [x] preços editáveis pelo painel
- [x] preço histórico por reserva
- [x] confirmação de comparecimento/falta
- [x] receita prevista e realizada
- [x] CI de sintaxe PHP
- [x] cupons de desconto
- [x] BarberCoins (fidelidade)
- [ ] relatórios mensais exportáveis
- [ ] dashboard com gráficos
- [ ] lembretes automáticos por WhatsApp
- [ ] testes de integração com MySQL isolado
- [ ] rate limiting persistente no login

---

Desenvolvido por [Vinícius Calegari](https://github.com/Vinicius-Calegari).
