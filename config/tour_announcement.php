<?php

/*
 * Divulgação da turnê nos teatros (spec 2026-12-24-divulgacao-turne-teatros-design,
 * DT2 a DT7). Toda a regra de quem recebe qual show fica aqui.
 */
return [

    // A lista pública dos eventos da Ciriguela no TakeTicket, lida na hora do disparo (DT6)
    'api_url' => 'https://taketicket.com.br/api/v1/events?organizer=ciriguela-sound',

    // O detalhe de cada show, com os tipos de ingresso: a lista não olha estoque nem datas de venda
    'api_event_url' => 'https://taketicket.com.br/api/v1/events/{slug}',

    // O link de cada show (DT7): o slug entra no lugar de {slug}
    'event_url' => 'https://taketicket.com.br/event/{slug}',

    'utm' => [
        'utm_source' => 'decasaemcasa',
        'utm_medium' => 'email',
        'utm_campaign' => 'turne-2027',
    ],

    // O assunto e o pré-cabeçalho do e-mail (DT11). O assunto da primeira versão era
    // "A turnê Todo Santo Dia passa perto de você"; trocar aqui troca em tudo.
    'subject' => 'Feliz Natal! Seu link especial da pré-venda chegou',
    'preheader' => 'Um recado do Marcos e o link da turnê Todo Santo Dia perto de você.',

    // O recado do Marcos (DT16): o vídeo e as imagens ficam em public/ e vão no git
    'video' => 'videos/recado-turne-2027.mp4',
    'video_poster' => 'images/recado-turne-2027-poster.jpg',
    'video_cover' => 'images/recado-turne-2027.jpg',

    // A página da Ciriguela no TakeTicket: o caminho da página /turne quando a API falha
    'organizer_url' => 'https://taketicket.com.br/organizador/ciriguela-sound',

    // "Garantir meu ingresso em Belo Horizonte", mas "no Rio de Janeiro" (cidade sem acento e minúscula => preposição)
    'city_prepositions' => [
        'rio de janeiro' => 'no',
    ],

    // A data da API vem em UTC; o e-mail fala na hora de Brasília
    'timezone' => 'America/Sao_Paulo',

    // Encontros de teste e criados por engano (DT2)
    'excluded_events' => [1, 13, 38, 39],

    // Chave do show => slug do evento no TakeTicket
    'shows' => [
        'BH' => 'pre-venda-turne-marcos-almeida-2027',
        'SP' => 'pre-venda-sp-turne-marcos-almeida-2027',
        'CAMPINAS' => 'pre-venda-campinas-turne-marcos-almeida-2027',
        'RIO' => 'pre-venda-rio-turne-marcos-almeida-2027',
        'VIX' => 'pre-venda-vix-turne-marcos-almeida-2027',
        'BSB' => 'pre-venda-bsb-turne-marcos-almeida-2027',
        'GOIANIA' => 'pre-venda-goiania-turne-marcos-almeida-2027',
    ],

    // (a) Pelo encontro em que a pessoa se inscreveu: id do encontro => chaves dos shows
    'by_event' => [
        2 => ['BH'],
        3 => ['BH'],
        4 => ['BH'],
        5 => ['BH'],
        6 => ['BH'],
        7 => ['RIO', 'BH'],
        8 => ['RIO'],
        9 => ['SP', 'CAMPINAS'],
        23 => ['SP', 'CAMPINAS'],
        24 => ['CAMPINAS', 'SP'],
        25 => ['CAMPINAS'],
        19 => ['CAMPINAS'],
        27 => ['GOIANIA'],
        28 => ['GOIANIA', 'BSB'],
        29 => ['GOIANIA', 'BSB'],
        30 => ['BSB'],
    ],

    // (b) Pela cidade digitada em city_neighborhood, comparada em minúsculas, sem
    // acento e como palavra inteira. Sem nomes ambíguos como Serra, Gama e Centro.
    // A ordem das chaves desempata a cidade que está nas duas listas (Anápolis e
    // Pirenópolis ficam mais perto de Goiânia): a primeira vira o botão do recado.
    'by_city' => [
        'BH' => ['belo horizonte', 'contagem', 'betim', 'nova lima', 'sabara', 'santa luzia', 'ribeirao das neves', 'vespasiano', 'lagoa santa', 'ibirite'],
        'SP' => ['sao paulo', 'guarulhos', 'osasco', 'santo andre', 'sao bernardo', 'sao caetano', 'diadema', 'maua', 'barueri', 'carapicuiba', 'taboao da serra', 'cotia', 'mogi das cruzes', 'sao jose dos campos'],
        'CAMPINAS' => ['campinas', 'valinhos', 'vinhedo', 'sumare', 'hortolandia', 'indaiatuba', 'paulinia', 'americana', 'jundiai', 'piracicaba', 'limeira', 'santa barbara', 'nova odessa', 'leme', 'ribeirao preto', 'sao carlos', 'araraquara', 'rio claro', 'bauru', 'mogi mirim', 'mogi guacu', 'atibaia', 'braganca paulista'],
        'RIO' => ['rio de janeiro', 'niteroi', 'sao goncalo', 'duque de caxias', 'nova iguacu', 'belford roxo', 'sao joao de meriti', 'marica', 'petropolis', 'volta redonda', 'barra mansa', 'resende', 'juiz de fora'],
        'VIX' => ['vitoria/es', 'vitoria - es', 'vitoria-es', 'vitoria es', 'vila velha', 'cariacica', 'guarapari', 'viana/es', 'linhares', 'colatina', 'cachoeiro', 'aracruz', 'espirito santo'],
        'GOIANIA' => ['goiania', 'aparecida de goiania', 'trindade', 'senador canedo', 'anapolis', 'pirenopolis', 'inhumas', 'goianira'],
        'BSB' => ['brasilia', 'taguatinga', 'ceilandia', 'aguas claras', 'samambaia', 'sobradinho', 'planaltina', 'asa sul', 'asa norte', 'lago sul', 'lago norte', 'sudoeste', 'cruzeiro/df', 'recanto das emas', 'vicente pires', 'valparaiso', 'aguas lindas', 'luziania', 'formosa', 'novo gama', 'cidade ocidental', 'anapolis', 'pirenopolis'],
    ],

    // Termo da lista acima que não conta quando o texto tem uma destas palavras
    // (também sem acento, sem caixa e como palavra inteira): nomes que são
    // bairros ou cidades de outro lugar. "São Paulo" como estado depois de outra
    // cidade continua contando: o show é no estado da pessoa.
    'city_exceptions' => [
        'campinas' => ['goiania', 'setor campinas'],
        'sao paulo' => ['belo horizonte', 'bh'],
        'santo andre' => ['belo horizonte', 'bh'],
        'sao bernardo' => ['belo horizonte', 'bh'],
        'sao goncalo' => ['rio abaixo'],
        'espirito santo' => ['pinhal'],
        'santa barbara' => ['mg', 'minas'],
        'trindade' => ['florianopolis', 'sc'],
    ],

];
