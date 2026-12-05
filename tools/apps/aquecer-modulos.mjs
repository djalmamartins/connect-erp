// Aquece a busca dos módulos Expo antes do Xcode compilar (ADR 0763).
// No Xcode 27 o passo "[Expo] Configure project" roda `ExpoModulesMacros scan-modules` com limite fixo de
// 5 segundos (expo-modules-autolinking 58.1.0). Na primeira vez, o macOS confere o programa novo e o disco
// externo do Mac ainda não tem os arquivos em cache: passa dos 5 s e a compilação para com "Scanning for
// @ExpoModule classes didn't complete". Rodando a mesma busca antes, sem pressa, a do Xcode fica rápida.
// Uso (na pasta do app):  node ../../tools/apps/aquecer-modulos.mjs
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';

const appDir = process.cwd();

// Além de aquecer, dá 10 minutos à busca do Xcode em vez de 5 s (no disco externo do Mac a primeira busca
// levou 139 s): troca o limite no moduleScanner.js do
// expo-modules-autolinking deste app (só em node_modules, que não vai para o Git; o npm ci desfaz e este
// passo refaz a cada abertura). Sem o arquivo ou já trocado, não faz nada.
for (const base of ['node_modules/expo-modules-autolinking', 'node_modules/expo/node_modules/expo-modules-autolinking']) {
  const file = path.join(appDir, base, 'build/platforms/apple/moduleScanner.js');
  try {
    const src = fs.readFileSync(file, 'utf8');
    const next = src.replace(/timeout: (5000|120000)\b/, 'timeout: 600000');
    if (next !== src) {
      fs.writeFileSync(file, next);
      console.log('Limite da busca dos módulos Expo no Xcode: 10 min (era 5 s).');
    }
  } catch {}
}
const require = createRequire(path.join(appDir, 'package.json'));
let scanner;
try {
  scanner = require('expo-modules-macros');
} catch {
  process.exit(0); // versão do Expo sem o scanner: nada a aquecer
}
if (typeof scanner.scanModules !== 'function') process.exit(0);

// Mesmos pacotes que o autolinking olha: os que têm expo-module.config.json em node_modules.
const nm = path.join(appDir, 'node_modules');
const roots = [];
const visit = (dir) => {
  if (fs.existsSync(path.join(dir, 'expo-module.config.json'))) roots.push(fs.realpathSync(dir));
};
for (const name of fs.readdirSync(nm)) {
  if (name.startsWith('.')) continue;
  const full = path.join(nm, name);
  if (name.startsWith('@')) {
    for (const sub of fs.readdirSync(full)) visit(path.join(full, sub));
  } else {
    visit(full);
  }
}
for (const nested of ['expo/node_modules']) {
  const dir = path.join(nm, nested);
  if (!fs.existsSync(dir)) continue;
  for (const name of fs.readdirSync(dir)) {
    if (name.startsWith('@')) {
      for (const sub of fs.readdirSync(path.join(dir, name))) visit(path.join(dir, name, sub));
    } else {
      visit(path.join(dir, name));
    }
  }
}

const started = Date.now();
try {
  const out = await scanner.scanModules(roots, { timeout: 900000 });
  console.log(`Módulos Expo conferidos: ${out.modules ? out.modules.length : 0} em ${roots.length} pacotes (${((Date.now() - started) / 1000).toFixed(1)} s).`);
} catch (error) {
  console.log(`Aviso: a busca dos módulos Expo não terminou (${error.message || error}). O Xcode tenta de novo.`);
}
