# Divulgação da turnê nos teatros

> Spec de 24/12/2026. O Marcos e o João combinaram usar a base de inscrições do
> De Casa em Casa para divulgar, por região, os shows da turnê Todo Santo Dia
> (Marcos Almeida, 2027) que estão à venda no TakeTicket. Decisões numeradas
> DT1 a DT15. Modelo: o disparo do e-mail do app
> (`2026-11-12-email-divulgacao-app-design.md`, DA1 a DA11, PR #11).

## Objetivo

Um disparo único de e-mail, rodado pelo João no servidor, que avisa quem se
inscreveu nos encontros sobre os shows da turnê perto dessa pessoa, com o link
de cada show no TakeTicket. Rodar o comando de novo nunca manda duas vezes para
a mesma pessoa.

## Base legal e o que isso exige

- **DT1. Interesse legítimo.** O termo aceito na inscrição diz "Autorizo o
  tratamento dos meus dados para logística, segurança e comunicações da turnê".
  Mesmo artista, mesmo público. Por isso o e-mail:
  - diz por que a pessoa está recebendo ("porque você se inscreveu no De Casa em
    Casa");
  - tem "Não quero mais receber" de um clique, com os cabeçalhos
    `List-Unsubscribe` (o link https assinado) e
    `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (RFC 8058);
  - e essa escolha vale para todo disparo de divulgação, este e os próximos
    (DT9), inclusive o `inscriptions:announce-app`.

## Quem recebe

- **DT2. Inscrições que entram.** Todas, de qualquer status menos `rejeitado`
  (`cancelado` entra: a pessoa esteve na turnê). Entram também as de encontros
  excluídos (o `SoftDeletes` do `Event` não importa aqui: a consulta lê só a
  inscrição e o `event_id`). Ficam de fora os encontros de teste e os criados por
  engano, os ids 1, 13, 38 e 39 (`excluded_events` no config).
- **DT3. Uma pessoa por e-mail.** As inscrições são agrupadas pelo e-mail
  normalizado (`Participant::normalizeEmail`, `mb_strtolower(trim())`). E-mail
  que o `FILTER_VALIDATE_EMAIL` recusa fica de fora e é contado à parte. A
  saudação usa o primeiro nome da inscrição mais recente da pessoa
  (`created_at` e `id` decrescentes), com a primeira letra maiúscula e o resto
  minúsculo ("MARIA" e "maria" viram "Maria").
- **DT4. Os shows de cada pessoa** são a soma de duas regras:
  - **(a) Pelo encontro em que ela se inscreveu** (`by_event` no config):
    2 a 6 viram BH; 7, Rio e BH; 8, Rio; 9 e 23, SP e Campinas; 24, Campinas e
    SP; 25 e 19, Campinas; 27, Goiânia; 28 e 29, Goiânia e Brasília; 30,
    Brasília.
  - **(b) Pela cidade que ela digitou em `city_neighborhood`** (`by_city` no
    config). O texto e os termos passam por minúsculas e sem acento
    (`Str::ascii`), com os espaços repetidos juntados. O termo precisa aparecer
    como palavra inteira: antes e depois dele não pode haver letra nem número
    (assim "leme" não pega "Lemes"). A lista evita nomes ambíguos como Serra,
    Gama e Centro.
  - **(c) Exceções por termo** (`city_exceptions` no config): o termo da regra
    (b) não conta quando o texto também tem uma destas palavras (comparadas do
    mesmo jeito, como palavra inteira), porque ali ele é bairro ou cidade de
    outro lugar:
    - campinas: goiania, setor campinas ("Setor Campinas, Goiânia");
    - sao paulo, santo andre e sao bernardo: belo horizonte, bh (bairros de BH);
    - sao goncalo: rio abaixo (São Gonçalo do Rio Abaixo, MG);
    - espirito santo: pinhal (Espírito Santo do Pinhal, SP);
    - santa barbara: mg, minas (Santa Bárbara, MG);
    - trindade: florianopolis, sc (bairro de Florianópolis).

    "São Paulo" como estado depois de outra cidade ("Osasco, São Paulo")
    continua contando: o show é no estado da pessoa.
  - Quem não tem show perto não recebe.
- **DT5. A regra fica em `config/tour_announcement.php`**: os encontros de
  fora, as duas regras, a chave de cada show e o slug dele no TakeTicket, o
  endereço da API e o UTM. Nada disso fica espalhado no código.

A conta que o João viu em produção dá 2152 pessoas (BH 592, SP 529, Campinas
789, Rio 33, Vitória 6, Brasília 483 e Goiânia 459). O `--dry-run` pode dar um
pouco diferente se aquela conta comparou por pedaço de texto e não por palavra
inteira (DT4b), e também porque desconta quem pediu para não receber e quem já
comprou.

## Os shows

- **DT6. Lidos na hora do disparo** de
  `GET https://taketicket.com.br/api/v1/events?organizer=ciriguela-sound`
  (pública, JSON; `data[]` com `slug`, `title`, `start_date`, `city`, `state`,
  `location` e `banner_url`). A lista vem em páginas de 15 e o `per_page` é
  ignorado. O `links.next` do TakeTicket perde o `organizer` (o `paginate` de
  lá não leva a query adiante), então a página seguinte é pedida no endereço do
  config trocando só o `page` que o `links.next` indica (até 10 páginas).
  - Cada chave do config é ligada a um slug: BH
    `pre-venda-turne-marcos-almeida-2027`, SP
    `pre-venda-sp-turne-marcos-almeida-2027`, CAMPINAS
    `pre-venda-campinas-turne-marcos-almeida-2027`, RIO
    `pre-venda-rio-turne-marcos-almeida-2027`, VIX
    `pre-venda-vix-turne-marcos-almeida-2027`, BSB
    `pre-venda-bsb-turne-marcos-almeida-2027` e GOIANIA
    `pre-venda-goiania-turne-marcos-almeida-2027`.
  - **A lista não olha estoque nem período de venda** (mostra todo evento
    publicado e futuro). Por isso cada show da lista é conferido em
    `GET https://taketicket.com.br/api/v1/events/{slug}` (`api_event_url`,
    pública, só evento publicado), que traz `ticket_types[]` com `available`,
    `sale_start` e `sale_end`. O show está à venda só se algum tipo tem
    `available > 0` e agora está entre `sale_start` e `sale_end`, a mesma regra
    do `TicketType::isOnSale` do TakeTicket.
  - Cada show fica com uma situação (`App\TourAnnouncement\TourCatalog`): "à
    venda", "esgotado" (há tipo no período, todos com `available` zero), "fora
    do período de venda" (nenhum tipo no período), "sem data futura" e "fora da
    API" (não veio na lista: cancelado, rascunho, fora do ar). Só "à venda" vai
    no e-mail; o `--dry-run` mostra a situação de cada um.
  - Quem fica sem nenhum show à venda não recebe naquela rodada e é contado à
    parte ("sem show à venda agora"); volta numa rodada seguinte se o show
    voltar a vender.
  - A API devolve a data em UTC (`2027-03-03T00:00:00Z` é 2 de março, 21h, em
    Brasília, como a página do show mostra). A data é convertida para
    `America/Sao_Paulo` antes de virar texto.
  - API fora do ar, resposta que não é JSON, detalhe de um show com erro ou
    estranho (outro `slug`, sem `ticket_types`): o comando dá erro e não envia
    nada (também no `--dry-run` e no `--to`). Nenhum show à venda: o envio e o
    `--to` dão erro; o `--dry-run` mostra a tabela e avisa que o envio não
    roda.
- **DT7. O link** é
  `https://taketicket.com.br/event/{slug}?utm_source=decasaemcasa&utm_medium=email&utm_campaign=turne-2027`.
  Sem preço no e-mail: muda por lote.

## Excluir quem já comprou

- **DT8. `--excluir-hashes=<arquivo>`.** Uma linha por hash:
  `CHAVE;sha256(e-mail normalizado)` tira aquele show do e-mail da pessoa, e só
  `sha256` tira todos. Linhas vazias e que começam com `#` são ignoradas. O hash
  é de `mb_strtolower(trim(email))`, em hexadecimal (maiúsculas aceitas).
  - Um show já comprado sai do e-mail daquela pessoa; sem show restante, ela não
    recebe e é contada como "já compraram".
  - Linha que não segue o formato, chave que não existe no config ou qualquer
    `@` no arquivo: o comando para sem enviar nada e diz só o número da linha
    (nunca o conteúdo). Arquivo que não existe ou não abre, também.
  - O arquivo é gerado fora daqui pelo João, no servidor do TakeTicket, pelo
    `scripts/taketicket-hashes-de-quem-comprou.php` (seção "Como o João roda em
    produção"). Ele nunca tem e-mail em claro, e este sistema nunca grava o
    arquivo.
  - **No envio de verdade o arquivo é obrigatório.** Sem ele, o comando para e
    explica; mandar sem o arquivo (inclusive para quem já comprou) só com a
    opção explícita `--sem-excluir-compradores`. As duas juntas dão erro. O
    `--dry-run` e o `--to` não precisam do arquivo; sem ele, o `--dry-run` avisa
    que quem já comprou também recebe.

## Pediram para não receber

- **DT9. "Não quero mais receber".**
  - Tabela nova `marketing_opt_outs` (migração só de criação): `email`
    normalizado, único e com collation binária (`utf8mb4_bin`, para que
    "joão@" e "joao@" nunca se confundam), e `opted_out_at`.
  - `GET /divulgacao/parar?email=...&signature=...` (link assinado, sem prazo)
    mostra o endereço e o botão "Não quero mais receber". Não grava nada: os
    leitores de link dos provedores abrem os links sozinhos.
  - `POST` no mesmo endereço grava (uma vez só; repetir não muda a data) e
    devolve a página de pronto direto, com 200, sem redirecionar. Sem CSRF: a
    assinatura é a credencial, e o `List-Unsubscribe-Post` dos provedores faz o
    POST de um clique sem cookie.
  - Assinatura inválida ou ausente dá 403 (middleware `signed:relative`). A
    assinatura é relativa: cobre só o caminho e a query, nunca o esquema e o
    host. O app não tem `TrustProxies`, então atrás do proxy da hospedagem ele
    pode se ver em `http` e a assinatura absoluta daria 403 no link https do
    e-mail. O link continua absoluto (`url()` em volta do
    `URL::signedRoute(..., absolute: false)`, em
    `MarketingOptOut::unsubscribeUrl`). E-mail inválido
    no link dá 404. O GET tem limite de 60 por minuto por IP; o POST não tem,
    porque o descadastro de um clique de muita gente chega dos mesmos servidores
    do Gmail e nenhum pode se perder (a assinatura já impede o abuso).
  - A página de pronto lembra que os avisos das inscrições continuam chegando:
    a escolha vale para divulgação, não para os e-mails da inscrição.
  - O comando nunca manda para quem está na tabela (confere na seleção e de novo
    antes de cada envio). O `inscriptions:announce-app` também passa a deixar
    essas pessoas de fora e a contá-las.

## Já receberam

- **DT10. Um por pessoa, para sempre.** Fica de fora quem tem, em
  `notifications`, `type = email`, `channel = tour_announcement` e
  `status = sent`, sem `metadata.sample`, para o mesmo e-mail normalizado
  (comparado no PHP, como na DA5). Falha (`failed`) e ignorado (`skipped`)
  voltam na rodada seguinte; quem já falhou vai para o fim da fila. O exemplo do
  `--to` não conta.

A seleção fica em `App\Participants\TourAnnouncementAudience`, que só lê. Cada
pessoa entra numa só contagem, nesta ordem: e-mail inválido, sem show perto,
pediram para não receber, já receberam, sem show à venda agora, já compraram.

## O e-mail

- **DT11. Modelo `emails/tour-announcement.blade.php`** no layout de sempre, e
  `emails/tour-announcement-text.blade.php` em texto puro (os dois vão no mesmo
  envio, para não cair em spam).
  - Remetente: o `MAIL_FROM` de sempre.
  - Assunto: "A turnê Todo Santo Dia passa perto de você". Selo: "Turnê 2027".
  - Saudação "Olá <primeiro nome>,"; sem nome (só no `--to`), "Olá!".
  - Texto, na voz do Marcos e da equipe, sem travessão e sem palavra com gênero:
    - "Você esteve com a gente nas casas, bem de perto. Agora a turnê Todo Santo
      Dia chega aos teatros, e queremos você lá."
    - "Separamos o show mais perto de você:" (ou "os shows", se mais de um).
    - Cada show: o banner (`banner_url`, com alt "Cartaz do show de Marcos
      Almeida em <cidade>"), a cidade com a UF, a data por extenso com o dia da
      semana e a hora ("Terça-feira, 2 de março de 2027, às 21h"), o teatro e o
      botão "Garantir meu ingresso". Travessão que venha no nome do teatro vira
      vírgula.
    - "Meia-entrada para quem tem direito, na página do show."
    - "Um abraço, Marcos Almeida e Equipe De Casa em Casa".
  - No rodapé (seção nova e opcional `footer_note` do layout, que os outros
    e-mails não usam): "Você recebe este e-mail porque se inscreveu no De Casa em
    Casa." e o link "Não quero mais receber".
  - O bloco "Acompanhe tudo pelo app" do layout some (`hide_app_links`): o
    assunto aqui é o show.
- **DT12. Envio.** `NotificationService::notifyTourAnnouncement` chama o
  `sendEmail` de sempre, com o canal `tour_announcement` e
  `metadata = ['inscription_id' => <a mais recente>, 'shows' => [chaves]]`.
  O `sendEmail` ganhou dois parâmetros opcionais: a view de texto puro e
  cabeçalhos que entram no lugar dos de sempre. A divulgação usa isso para
  trocar o `mailto:` do `List-Unsubscribe` pelo link https assinado e para
  mandar a `Resend-Idempotency-Key` (`turne-2027-` mais o sha256 do e-mail):
  se uma nova tentativa repetir um envio que o Resend já aceitou, ele descarta
  a cópia por 24 horas. O exemplo do `--to` vai sem a chave, para poder ser
  mandado de novo. Os outros e-mails não mudam.
  - **409 `invalid_idempotent_request` conta como entregue.** O Resend devolve
    esse erro quando a mesma chave chega com outro conteúdo (o link de
    descadastro ou um show que mudou entre as rodadas): o primeiro envio já foi
    aceito. Com a chave de idempotência no envio, esse erro grava a notificação
    como `sent` com `metadata.idempotent_replay = true`, e não como falha que
    voltaria na rodada seguinte. Sem a chave (o `--to`), continua sendo falha.

## O comando

- **DT13. `php artisan inscriptions:announce-tour`.**
  - `--dry-run` não envia nada. Mostra os shows lidos da API (chave, cidade,
    data, se está à venda) com as pessoas que recebem cada um, quantas pessoas
    recebem e quantas ficam de fora em cada caso. Mostra também o mailer e o
    servidor de envio (nunca a senha), para conferir o provedor.
  - `--to=<e-mail>` manda um exemplo só para esse endereço, sem nome, com todos
    os shows à venda e `metadata.sample = true`. Não conta como recebido. E-mail
    inválido ou `--to` sem valor dão erro e não enviam nada. `--to` com
    `--dry-run` também.
  - `--excluir-hashes=<arquivo>` (DT8), no `--dry-run` e no envio, onde é
    obrigatório; `--sem-excluir-compradores` manda sem ele.
  - `--limite=N` manda só para as N primeiras pessoas da fila desta rodada
    (inteiro maior que zero, senão erro). A confirmação e a barra contam só
    essas N; no fim, diz quantas ficaram para a próxima rodada. Rodar de novo
    continua de onde parou (DT10).
  - `--liberar-trava` libera a trava de uma rodada que morreu no meio (SSH
    caiu) e não envia nada. É o lugar do `cache:forget`: a trava é um
    `Cache::lock`, que o `cache:forget` não solta em todo driver.
  - Sem `--dry-run` nem `--to`: mostra os mesmos números, pede confirmação (o
    padrão é "não") e manda um por um, com barra de progresso. No fim, enviados,
    falhas e pulados; se houve falha, diz que basta rodar de novo.
- **DT14. Ritmo e proteções** (as da DA9 e da DA10, mais as daqui):
  - 1 segundo entre um envio e outro (`Sleep`), abaixo do limite de
    requisições por segundo da API do Resend.
  - Cada chamada ao Resend espera no máximo 30 segundos (10 para conectar). O
    cliente do pacote `resend/resend-laravel` usa um Guzzle sem tempo limite;
    o `AppServiceProvider` registra o `Resend\Contracts\Client` de novo com o
    tempo limite (`AppServiceProvider::RESEND_TIMEOUT`), sem mexer no `vendor`.
    Os providers do app registram depois dos pacotes, então este vence, e o
    transporte `resend` do e-mail usa o mesmo cliente. Uma chamada presa vira
    falha da pessoa (volta na rodada seguinte) em vez de segurar a rodada e a
    trava.
  - Sem mailer, ou `log` e `array` em produção: erro, nada enviado. Em
    produção, `APP_URL` precisa começar com `https://`, porque o link de
    descadastro sai dele.
  - Uma segunda rodada ao mesmo tempo é recusada por um `Cache::lock` que dura
    o tempo estimado da rodada (3 segundos por pessoa, no mínimo 1 hora).
  - Antes de cada envio, confere de novo se a pessoa já recebeu ou pediu para não
    receber.
  - Erro de limite ou de cota do provedor (429, "Too many requests", "rate
    limit", "quota" na mensagem gravada em `notifications.error_message`) para
    a rodada na hora, sem esperar 3 falhas, e diz para rodar de novo mais tarde.
  - Fora isso, para depois de 3 falhas seguidas e diz o mesmo.

## Painel

- **DT15.** "Divulgação da turnê" entra no filtro e nos rótulos de
  Notificações. O botão "Reenviar" some nas linhas desse canal e o
  `NotificationResendService` recusa o reenvio: o e-mail depende dos shows à
  venda na hora e do descadastro, e rodar o comando de novo já é o reenvio. O
  "Reenviar pendentes" ignora o canal, como faz com o do app.

## Testes (PHPUnit, MySQL)

- Seleção: as duas regras e a soma delas, palavra inteira, as exceções de
  cidade (os 19 casos: "Setor Campinas, Goiânia", os bairros de BH, São Gonçalo
  do Rio Abaixo, Espírito Santo do Pinhal, Santa Bárbara de MG, Trindade de
  Florianópolis, e "Osasco, São Paulo" ainda contando), a deduplicação com o
  nome da inscrição mais recente, os encontros de teste fora, o rejeitado fora
  e o cancelado dentro, a inscrição de encontro excluído dentro, o e-mail
  inválido contado, quem já recebeu e quem pediu para não receber fora.
- API com `Http::fake`: os shows, o show ausente, a data em Brasília, a API fora
  do ar, a página seguinte pedida com o `organizer` (o `links.next` sem ele),
  o esgotado e o fora do período de venda fora do e-mail com a situação de
  cada um, e o detalhe com erro ou estranho dando erro.
- Exclusão por hash: por show, de todos, e arquivo com linha inválida ou com
  `@` recusado.
- Opt-out: GET não grava, POST grava, o POST pelo `action` do formulário da
  página grava, o link vale com outro esquema e host (assinatura relativa),
  assinatura inválida dá 403, o comando não manda para quem saiu, e o
  `announce-app` também não.
- Comando: `--dry-run` não envia e mostra os números (e o show fora da API), o
  envio confirmado manda um por pessoa com os cabeçalhos e o texto puro, rodar
  de novo não manda, quem sai no meio da rodada é pulado, `--to` manda o
  exemplo com os sete shows sem tirar ninguém da lista, o limite do provedor
  para na hora, 3 falhas seguidas param e voltam na rodada seguinte, a trava e
  as proteções. E mais: o `--dry-run` com a situação de cada show (esgotado,
  fora do período, fora da API) e quem só tinha o esgotado contado à parte; o
  detalhe com erro parando sem enviar; o envio sem o arquivo de hashes recusado
  e as duas opções juntas também; o `--limite` mandando as N primeiras e a
  rodada seguinte continuando, e o `--limite` inválido; o 409 de idempotência
  gravado como enviado (e como falha no `--to`, sem a chave); o
  `--liberar-trava`; o HTML no nome do teatro e da cidade escapado.
- Resend: o cliente sai com tempo limite de 30 segundos.
- E-mail: o texto, os links com UTM, nenhum travessão.

## Fora do escopo

- Envio pelo painel e agendamento no `Kernel`: é um disparo único.
- Ler o banco do TakeTicket daqui: o João gera o arquivo de hashes lá.
- WhatsApp e push.

## Riscos

- **Cota do Resend.** O De Casa em Casa manda pela mesma conta do Resend do
  TakeTicket (João, 24/12/2026): plano de 50 mil e-mails por mês, sem limite
  diário. A cota é dividida com todos os e-mails do TakeTicket (ingressos,
  lembretes de compra, alertas, envios em massa) e com os e-mails da inscrição
  daqui. Os cerca de 2.152 e-mails cabem com folga, mas vale olhar o uso do mês
  no painel do Resend antes de disparar. O `--dry-run` mostra o mailer, para
  conferir que é o `resend`.
- **Ritmo.** Com 1 por segundo, 2.152 e-mails levam uns 40 minutos. Um 429 ou
  um erro de cota para a rodada na hora (DT14), e rodar de novo continua de
  onde parou.
- O domínio do `MAIL_FROM` precisa estar verificado no Resend (SPF e DKIM) e
  ter DMARC, ou boa parte vai para o spam: o Gmail exige isso de quem manda
  muito.
- SSH que cai no meio para a rodada; a trava segura uma nova rodada até
  expirar (3 segundos por pessoa da rodada, no mínimo 1 hora). Rodar dentro do
  `screen` (ou do `tmux`) se a HostGator tiver; se a rodada morrer, conferir
  que nenhuma outra está rodando e usar `--liberar-trava`.
- A lista de cidades compara por palavra inteira e tem as exceções da DT4c,
  mas ainda pode haver nomes que são bairros de outras cidades ("Sumaré" em São
  Paulo, "Vila Formosa" em São Paulo, "Leme" no Rio). Quem mora ali recebe um
  show a mais. O config é o lugar de ajustar.
- O 409 contado como entregue (DT12) supõe que o Resend só guarda a chave de
  idempotência de um envio que ele aceitou. Isso não foi conferido na
  documentação (a página não abriu daqui). Se ele também guardar a chave de um
  envio recusado, alguém poderia ficar como recebido sem ter recebido: as
  linhas com `metadata.idempotent_replay` em Notificações mostram quantas
  foram, para conferir no painel do Resend.
- A situação de cada show é lida na hora: um show que esgota no meio da rodada
  continua no e-mail de quem ainda vai receber naquela rodada. Rodadas curtas
  (`--limite`) diminuem isso.

## Como o João roda em produção

1. **Deploy** (o de sempre, `docs/infra/publicacao-lojas.md`, seção 1):
   - backup do banco (o `mysqldump` da seção 1);
   - `git pull origin main`;
   - logo em seguida `php artisan migrate --force` (cria `marketing_opt_outs`);
   - `php artisan config:cache && php artisan route:cache && php artisan view:clear`.
2. **Gerar o arquivo de quem já comprou**, do seu Mac, na raiz deste repositório.
   O script é só leitura (transação `READ ONLY` no MySQL), roda como `www-data`
   com o PHP do TakeTicket e imprime só `CHAVE;sha256`, uma linha por pessoa e
   show: os compradores dos pedidos pagos e os participantes dos ingressos
   válidos ou já usados dos 7 eventos da `ciriguela-sound`. O resumo (quantas
   linhas por show) sai no terminal; o arquivo chega direto no Mac, sem cópia no
   servidor:

   ```bash
   ssh helpflux 'sudo -u www-data -H php8.4 -- /var/www/taketicket' \
     < scripts/taketicket-hashes-de-quem-comprou.php > ~/hashes-turne.txt
   ```

   O `php8.4 --` lê o script da entrada padrão, então nada fica gravado no
   servidor. Isso supõe que o SSH do `helpflux` entra como root (o `sudo` não
   pede senha). O script foi conferido contra as migrações do TakeTicket num
   banco local com dados fictícios: pedido pago e ingresso válido ou usado
   entram; pedido estornado, pendente, ingresso cancelado e evento de outra
   organizadora ficam de fora.

   Proteger o arquivo logo que ele chega (são hashes, mas de e-mails de
   compradores): `chmod 600 ~/hashes-turne.txt`.

   Depois, para a HostGator, fora da pasta do site:
   `scp ~/hashes-turne.txt <o SSH da HostGator>:~/hashes-turne.txt` e, lá,
   `chmod 600 ~/hashes-turne.txt`.
3. **Exemplo:** `php artisan inscriptions:announce-tour --to=<seu e-mail>`.
   Conferir o e-mail que chegou, os banners, os links e o rodapé. Abrir o "Não
   quero mais receber" do e-mail no navegador e conferir que a página abre (com
   o botão, e não um 403: o app não tem `TrustProxies`, e a assinatura relativa
   da DT9 existe por isso). **Não clicar no botão**: o seu e-mail entraria na
   lista de quem saiu.
4. **Quem pediu para sair pela caixa do `noreply@`.** O e-mail do app (PR #11)
   tinha o `List-Unsubscribe` com `mailto:`: quem clicou em "Cancelar
   inscrição" no Gmail mandou um e-mail para o `noreply@`. Antes do disparo,
   abrir essa caixa e gravar cada endereço que pediu para sair:

   ```bash
   php artisan tinker
   >>> App\Models\MarketingOptOut::record('pessoa@exemplo.com');
   ```

   (uma linha por endereço; repetir não faz mal). O `--dry-run` seguinte já
   conta essas pessoas em "pediram para não receber".
5. **Números:** `php artisan inscriptions:announce-tour --dry-run --excluir-hashes=$HOME/hashes-turne.txt`.
   Conferir a situação de cada show (só "à venda" vai no e-mail), as pessoas
   por show, quem fica de fora e o mailer (`resend`).
6. **Disparo em duas etapas**, dentro do `screen` (`screen -S turne`; se o SSH
   cair, `screen -r turne` volta para a rodada):
   - primeiro 200: `php artisan inscriptions:announce-tour --excluir-hashes=$HOME/hashes-turne.txt --limite=200`
     e confirmar;
   - olhar o painel do Resend (Emails e Metrics): devoluções (bounce) e
     marcações de spam. Se estiverem altas, parar aqui e ver o que aconteceu;
   - depois o resto: o mesmo comando sem o `--limite` (ou com `--limite` em
     blocos), que continua de onde parou.

   Se a rodada parar (limite, cota ou SSH), gere o arquivo de hashes de novo e
   rode de novo: só quem não recebeu volta para a lista. Se ela morreu sem
   soltar a trava ("Já tem um envio da divulgação da turnê em andamento"), confira que nenhuma outra
   está rodando e use `php artisan inscriptions:announce-tour --liberar-trava`.
7. Depois do último envio, apagar o arquivo de hashes **nos dois lugares**:
   `rm ~/hashes-turne.txt` no Mac e na HostGator.
