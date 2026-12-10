<?php

declare(strict_types=1);

/*
 * Explicações das telas (ADR 0309) da Minha empresa (ADR 0703): o financeiro da própria Connect.
 * Conferido no código: Source\Services\Erp\CompanyFinance e Source\Controllers\Erp\Connect\CompanyFinanceScreens.
 * Nota fiscal da Connect (ADR 0811): Source\Services\Erp\Nfse\CompanyNfse e Source\Controllers\Erp\Connect\CompanyNfseScreens.
 */

$separate = 'É o dinheiro da própria Connect, separado do dinheiro dos condomínios: nada daqui aparece no financeiro, na prestação de contas nem no app do morador.';
$access = 'Só o Administrador global, com acesso a todos os condomínios, abre estas telas.';
$nfseOff = 'Com as notas fiscais desligadas em Studio › Configurações › Modo de teste, nenhuma nota é pedida nem enviada. Em teste, as notas vão para a produção restrita da Receita e não têm valor fiscal.';

return [
    'CN-016' => [
        'faz' => 'Mostra o financeiro da própria Connect no mês: quanto entrou, quanto saiu, quanto sobrou, o que ainda falta receber e pagar, os totais por categoria, o que precisa de atenção e os últimos 6 meses.',
        'por_tras' => [
            'Ao abrir o mês, o sistema cria sozinho as contas das contas fixas ativas e as entradas dos honorários ativos, sem repetir. Isso vai só até o mês seguinte ao atual.',
            'Entrou e saiu contam só o que foi marcado como recebido ou pago. Lançamentos cancelados não entram em nenhum total.',
            'Conta sem valor (luz e água, quando o valor varia) aparece em "Precisa de atenção" até alguém confirmar o valor.',
            $separate,
            $access,
        ],
    ],
    'CN-017' => [
        'faz' => 'Lista as entradas e saídas do mês da Connect. Os honorários dos condomínios e as contas fixas aparecem sozinhos; aqui você confirma o valor, marca o que foi pago ou recebido e lança uma receita ou despesa avulsa.',
        'por_tras' => [
            'O mês de cada lançamento é o mês do vencimento. Mudar o vencimento para outro mês muda o lançamento de mês.',
            'Saída com "Repetir todo mês" vira uma conta fixa no dia do vencimento, e os próximos meses aparecem sozinhos. Mudar o lançamento de um mês vale só para aquele mês: mudar a conta fixa depois não desfaz essa mudança.',
            'O honorário acompanha o valor do contrato enquanto estiver em aberto. Se o contrato deixa de estar ativo, o honorário em aberto do mês é cancelado.',
            'Um lançamento pago não muda: desfaça o pagamento antes. Cancelar pede o motivo, e a conta fixa ou o honorário cancelado não volta a aparecer naquele mês.',
            'Toda gravação entra no histórico (auditoria).',
            $access,
        ],
    ],
    'CN-018' => [
        'faz' => 'Guarda as contas que a Connect paga todo mês, como aluguel, Cemig, Copasa, telefone, contador, folha e os impostos, com o valor, o dia de vencimento e a forma de pagamento. Cada conta ativa vira a conta do mês em Entradas e saídas.',
        'por_tras' => [
            'A conta de valor que varia nasce todo mês sem valor, para confirmar quando a fatura chegar.',
            'Vencimento no dia 29, 30 ou 31 cai no último dia dos meses mais curtos.',
            'Mudar a conta atualiza as contas em aberto deste mês em diante, menos as que foram mudadas à mão só naquele mês. Pausar ou encerrar cancela as em aberto desses meses; as já pagas ficam como estão.',
            'Os nomes sugeridos são de Minas Gerais e servem só de ajuda: cada imposto é cadastrado conforme a guia que a Connect recebe.',
            $access,
        ],
    ],
    'CN-028' => [
        'faz' => 'Lista as notas fiscais da Connect para os condomínios, pelos honorários, 50 por página. Filtra por mês, situação e condomínio ou número da nota. Daqui você emite de novo uma nota que não saiu, cancela um pedido, confere o XML antes de enviar e baixa a nota autorizada.',
        'por_tras' => [
            'A nota leva a Connect como prestadora e o condomínio como tomador, com o valor e a descrição do contrato no momento do pedido, e vai para o Emissor Nacional assinada com o certificado A1 da Connect.',
            'Sem resposta da Receita, a nota vai de novo sozinha até seis vezes; recusada, mostra o motivo.',
            'Cancelar aqui só desfaz o pedido ainda não emitido. Nota autorizada só se cancela no Emissor Nacional.',
            $nfseOff,
            $access,
        ],
    ],
    'CN-029' => [
        'faz' => 'Gera as notas do mês: mostra quantos contratos ativos há, quantos já têm nota e quais condomínios ainda não têm. Um botão pede a nota de todos os que faltam, outro envia a fila para a Receita, e cada linha tem o seu Emitir.',
        'por_tras' => [
            'Só entram os condomínios com contrato de honorários ativo no mês. Cada contrato tem no máximo um pedido aberto por mês, então clicar duas vezes não repete a nota.',
            'Enviar a fila manda até 50 notas por vez. Se sobrar, clique de novo.',
            'Com "Emitir sozinha todo mês" ligado em Dados fiscais, o sistema faz os dois passos sozinho no dia escolhido.',
            $nfseOff,
            $access,
        ],
    ],
    'CN-030' => [
        'faz' => 'Guarda o certificado digital A1 (e-CNPJ) da Connect, que assina as notas dos honorários. Mostra o titular, o CNPJ e a validade, e deixa trocar ou remover o certificado.',
        'por_tras' => [
            'O CNPJ do certificado precisa ser o mesmo da Connect cadastrado em Studio › Configurações.',
            'O certificado e a senha ficam cifrados no cofre do sistema e nunca voltam para a tela nem podem ser baixados.',
            'Sem certificado, ou com ele vencido, as notas ficam com a situação "Falta dado" até enviar outro.',
            $access,
        ],
    ],
    'CN-031' => [
        'faz' => 'Guarda os dados da Connect que vão em cada nota: inscrição municipal, regime tributário, alíquotas, código do serviço, série e os códigos do IBS/CBS. Aqui também se liga a emissão sozinha todo mês e o dia dela.',
        'por_tras' => [
            'O código IBGE vem com 3118304 (Conselheiro Lafaiete) e o código do serviço com 171201 (administração de bens de terceiros). Confira com o contador antes de mudar.',
            'Os códigos do IBS/CBS (cIndOp, CST e cClassTrib) vão os três juntos ou nenhum.',
            'O CNPJ e a razão social não ficam aqui: vêm de Studio › Configurações.',
            $access,
        ],
    ],
];
