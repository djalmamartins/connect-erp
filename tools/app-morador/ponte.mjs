// Ponte do celular para o Connect que roda no Docker do Mac (ADR 0303).
// O container só escuta em 127.0.0.1, então o celular no mesmo Wi-Fi não alcança. Esta ponte
// escuta na rede local e repassa SÓ as rotas do app do morador (/api/v1/resident/*) e o
// /api/v1/health. ERP, Studio, site e o resto da API continuam fora do alcance da rede.
// Uso: node tools/app-morador/ponte.mjs [porta-da-ponte] [porta-do-connect]
import http from 'node:http';

const listenPort = Number(process.argv[2] || 8090);
const targetPort = Number(process.argv[3] || process.env.CONNECT_HTTP_PORT || 8088);
// PONTE_APP=sac (tools/app-sac/celular.sh, ADR 0660): repassa só as rotas dos apps da equipe (login, SAC, Meu Dia e anexos).
// PONTE_APP=leituras (tools/app-leituras/celular.sh, ADR 0695): login da equipe e as rotas das leituras.
// PONTE_APP=ponto (tools/app-ponto/celular.sh, ADR 0697): só as rotas do app Connect Ponto (celular ativado).
// PONTE_APP=portaria (tools/app-portaria/celular.sh, ADR 0696): só as rotas do app Portaria.
const teamApp = process.env.PONTE_APP === 'sac';
const readingsApp = process.env.PONTE_APP === 'leituras';
const gatehouseApp = process.env.PONTE_APP === 'portaria';
const clockApp = process.env.PONTE_APP === 'ponto';
const allowed = (path) =>
  path === '/api/v1/health' ||
  (clockApp
    ? path.startsWith('/api/v1/time-clock/app/')
    : gatehouseApp
    ? path.startsWith('/api/v1/gatehouse-app/')
    : readingsApp
    ? path.startsWith('/api/v1/team/') || path.startsWith('/api/v1/meter-readings/')
    : teamApp
      ? ['/api/v1/team/', '/api/v1/sac/', '/api/v1/ticket-attachments/', '/api/v1/inspections/'].some((p) => path.startsWith(p)) ||
        ['/api/v1/my-day', '/api/v1/inspections'].includes(path) ||
        path.startsWith('/api/v1/my-day/')
      : path.startsWith('/api/v1/resident/'));
// Miniaturas das fotos de perfil da equipe (ADR 0704): a API manda http://localhost/storage/images/cache/...,
// o app troca o servidor pelo da ponte e a ponte entrega só essas imagens, só para ler (GET/HEAD).
const thumbnail = (method, path) =>
  (teamApp || readingsApp) && (method === 'GET' || method === 'HEAD') && /^\/storage\/images\/cache\/[A-Za-z0-9._-]+\.(jpe?g|png|webp)$/.test(path);

const server = http.createServer((req, res) => {
  const parsed = new URL(req.url || '/', 'http://ponte');
  const path = parsed.pathname;
  if ((!allowed(path) && !thumbnail(req.method, path)) || path.includes('..')) {
    res.writeHead(404, { 'Content-Type': 'application/json; charset=utf-8' });
    res.end(JSON.stringify({ error: { code: 'not_found', message: teamApp ? 'A ponte do celular só repassa os apps da equipe.' : 'A ponte do celular só repassa o app do morador.' } }));
    return;
  }
  const upstream = http.request(
    { host: '127.0.0.1', port: targetPort, method: req.method, path: path + parsed.search, headers: { ...req.headers, host: 'localhost' } },
    (up) => {
      console.log(`${new Date().toLocaleTimeString('pt-BR')} ${req.method} ${path} -> ${up.statusCode}`);
      res.writeHead(up.statusCode || 502, up.headers);
      up.pipe(res);
    },
  );
  upstream.on('error', () => {
    console.log(`${new Date().toLocaleTimeString('pt-BR')} ${req.method} ${path} -> sem resposta do Connect`);
    if (!res.headersSent) {
      res.writeHead(502, { 'Content-Type': 'application/json; charset=utf-8' });
    }
    res.end(JSON.stringify({ error: { code: 'bad_gateway', message: 'O Connect não respondeu no Docker do Mac.' } }));
  });
  req.pipe(upstream);
});

// Porta ocupada (outro app já abriu a ponte nela): sai com aviso claro, para o celular.sh parar em vez de o
// celular falar com a ponte de outro app (ADR 0721).
server.on('error', (error) => {
  console.error(error && error.code === 'EADDRINUSE'
    ? `A porta ${listenPort} já está em uso por outro programa (outro app aberto?). A ponte não abriu.`
    : `A ponte não abriu: ${error && error.message}`);
  process.exit(1);
});

server.listen(listenPort, '0.0.0.0', () => {
  console.log(`Ponte do celular ouvindo na porta ${listenPort}, repassando para 127.0.0.1:${targetPort}`);
});
