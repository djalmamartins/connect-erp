"""Caixa fictícia do webmail local (ADR 0719): e-mails inventados de Minas Gerais, nenhum dado real.

Uso: python3 tools/webmail/teste/semear.py [porta]  (pymap rodando em 127.0.0.1, sem TLS)
"""
import email.utils
import imaplib
import sys
import time
from email.message import EmailMessage

USER = 'djalma.martins@connectcondominios.com.br'
port = int(sys.argv[1]) if len(sys.argv) > 1 else 1143
M = imaplib.IMAP4('127.0.0.1', port)
M.login(USER, 'teste123')
M.select('INBOX')
_, found = M.search(None, 'ALL')
for n in found[0].split():
    M.store(n, '+FLAGS', '\\Deleted')
M.expunge()

msgs = [
    ('Copasa <faturas@copasa.exemplo.com.br>', 'Fatura de novembro disponível',
     'A fatura do Ed. Pampulha, referente a novembro, já está disponível. Vencimento em 10/12.', 'Seen', 5),
    ('Cemig <avisos@cemig.exemplo.com.br>', 'Aviso de manutenção programada',
     'Bairro Buritis, quarta-feira das 8h às 12h. Pode faltar energia nos prédios da região.', 'Seen', 4),
    ('Ana Moreira <sindica@serraverde.exemplo.com.br>', 'Pauta da assembleia de dezembro',
     'Djalma, conseguimos incluir a troca do portão na pauta?', '', 3),
    ('Banco Inter <extrato@inter.exemplo.com.br>', 'Extrato semanal da conta do condomínio',
     'Resumo da movimentação de 23/11 a 29/11.', '', 2),
    ('Residencial Serra Verde <sindico@serraverde.exemplo.com.br>', 'Orçamento da pintura da fachada',
     'Bom dia, Djalma.\n\nSegue o orçamento das três empresas para a pintura da fachada do bloco A. '
     'O conselho prefere a segunda proposta, que inclui a lavagem e garantia de 3 anos.\n\n'
     'Conseguimos levar para a assembleia de dezembro?\n\nObrigada,\nAna Moreira\n'
     'Síndica, Residencial Serra Verde · Belo Horizonte, MG', '', 1),
]
for sender, subject, body, flag, hours in msgs:
    m = EmailMessage()
    m['From'] = sender
    m['To'] = USER
    m['Subject'] = subject
    m['Date'] = email.utils.formatdate(time.time() - hours * 3600, localtime=True)
    m.set_content(body)
    M.append('INBOX', '(\\%s)' % flag if flag else '', imaplib.Time2Internaldate(time.time() - hours * 3600), m.as_bytes())
M.logout()
print('Caixa fictícia pronta: %d e-mails em %s' % (len(msgs), USER))
