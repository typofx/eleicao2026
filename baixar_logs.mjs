/*Baixa os logs das urnas (logd.dat) do 2º turno de 2026 em BR/{UF}/{Município}/{zona}/{seção}.dat
  node baixar_logs.mjs --uf ac
  node baixar_logs.mjs --uf sp --mun "Santos,São Paulo"
  node baixar_logs.mjs --mun 01120            (código TSE ou IBGE também vale, em qualquer UF)
  node baixar_logs.mjs --uf sp --mun "santos" --zona 118 --secao 1,2,3
  node baixar_logs.mjs                        (Brasil inteiro + exterior)]
  OBS: colocar "" caso o nome do município, outro parametro seja composto
Rodar de novo retoma: arquivos já baixados são pulados. Progresso em stdout, falhas em erros.txt.*/

import { appendFile, mkdir, rename, stat, writeFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import { parseArgs } from "node:util";
import { inflateRawSync } from "node:zlib";

const BASE = "https://resultados.tse.jus.br/oficial/ele2026/arquivo-urna/3221";
const UFS = "ac al am ap ba ce df es go ma mg ms mt pa pb pe pi pr rj rn ro rr rs sc se sp to zz".split(" ");

const { values: args } = parseArgs({
  options: {
    uf: { type: "string", default: UFS.join(",") },
    mun: { type: "string" },
    zona: { type: "string" },
    secao: { type: "string" },
    saida: { type: "string", default: "BR" },
    workers: { type: "string", default: "32" },
    timeout: { type: "string", default: "30" },
  },
});

const ufs = args.uf.toLowerCase().split(",");
for (const u of ufs) if (!UFS.includes(u)) throw new Error(`UF inválida: ${u}`);

const semAcento = (s) => s.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase().trim();
const filtroMun = args.mun ? new Set(args.mun.split(",").map(semAcento)) : null;
// "8" e "0008" valem igual
const listaNumeros = (v) => (v ? new Set(v.split(",").map((n) => n.trim().padStart(4, "0"))) : null);
const filtroZona = listaNumeros(args.zona);
const filtroSecao = listaNumeros(args.secao);

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (msg) => console.log(`${new Date().toLocaleString("pt-BR")} ${msg}`);

async function get(url, tentativas = 2) {
  for (let i = 0; ; i++) {
    try {
      // o timeout também vale para a leitura do corpo
      const r = await fetch(url, { headers: { "User-Agent": "Mozilla/5.0" }, signal: AbortSignal.timeout(args.timeout * 1000) });
      if (r.ok || r.status === 404) return r;
      if (![429, 500, 502, 503, 504].includes(r.status) || i >= tentativas) throw new Error(`HTTP ${r.status}`);
    } catch (e) {
      if (i >= tentativas || e.message.startsWith("HTTP")) throw e;
    }
    await sleep(2000 * 2 ** i);
  }
}

// o TSE publica só em maiúsculas: "OLHO D'ÁGUA DAS FLORES" -> "Olho d'Água das Flores"
const MINUSCULAS = new Set(["de", "da", "do", "das", "dos", "e"]);
function nomeMunicipio(nm) {
  return nm
    .toLowerCase()
    .split(" ")
    .map((p, i) => {
      if (i > 0 && MINUSCULAS.has(p)) return p;
      if (p.startsWith("d'")) return "d'" + p.charAt(2).toUpperCase() + p.slice(3);
      return p.replace(/(^|-)(\p{L})/gu, (_, sep, c) => sep + c.toUpperCase());
    })
    .join(" ");
}

// O .jez é um ZIP. Normalmente só tem o logd.dat, mas urna recarregada (ex.: contingência) traz antes
// o log antigo arquivado como "<urna><data>-01.jez", então procura a entrada pelo nome.
function extrairLogd(zip) {
  for (let o = 0; zip.readUInt32LE(o) === 0x04034b50; ) {
    const metodo = zip.readUInt16LE(o + 8);
    const tamanho = zip.readUInt32LE(o + 18);
    const nome = zip.subarray(o + 30, o + 30 + zip.readUInt16LE(o + 26)).toString();
    const inicio = o + 30 + zip.readUInt16LE(o + 26) + zip.readUInt16LE(o + 28);
    if (nome === "logd.dat") {
      if (metodo !== 8) throw new Error(`zip inesperado (método ${metodo})`);
      const dat = inflateRawSync(zip.subarray(inicio, inicio + tamanho));
      if (dat.length !== zip.readUInt32LE(o + 22)) throw new Error("logd.dat incompleto");
      return dat;
    }
    o = inicio + tamanho;
  }
  throw new Error("logd.dat não encontrado no jez");
}

const existe = (p) => stat(p).then(() => true, () => false);

async function baixarSecao(uf, { mun, nome, zona, sec, principal }) {
  // seção agregada: votou na urna da seção principal, o log dela está lá
  if (principal) return "agregada";
  const destino = join(args.saida, uf.toUpperCase(), nome, zona, `${sec}.dat`);
  if (await existe(destino)) return "pulado";
  const dir = `${BASE}/dados/${uf}/${mun}/${zona}/${sec}`;
  const r = await get(`${dir}/p003221-${uf}-m${mun}-z${zona}-s${sec}-aux.json`);
  if (r.status === 404) return "sem dados";
  const logs = (await r.json()).hashes.flatMap((h) => h.arq.filter((a) => a.tp === "log").map((a) => `${dir}/${h.hash}/${a.nm}`));
  if (!logs.length) return "sem dados";
  //medimos o Brasil inteiro e nenhuma seção tem mais de um log; se aparecer, fica o último
  const jez = await get(logs.at(-1));
  if (!jez.ok) throw new Error(`log HTTP ${jez.status}`);
  const dat = extrairLogd(Buffer.from(await jez.arrayBuffer()));
  await mkdir(dirname(destino), { recursive: true });
  await writeFile(destino + ".tmp", dat);
  await rename(destino + ".tmp", destino);
  return "ok";
}

for (const uf of ufs) {
  const cfg = await (await get(`${BASE}/config/${uf}/${uf}-p003221-cs.json`)).json();
  const fila = cfg.abr.flatMap((a) =>
    a.mu
      .filter((m) => !filtroMun || filtroMun.has(semAcento(m.nm)) || filtroMun.has(m.cd) || filtroMun.has(m.cdi))
      .flatMap((m) =>
        m.zon
          .filter((z) => !filtroZona || filtroZona.has(z.cd))
          .flatMap((z) =>
            z.sec
              .filter((s) => !filtroSecao || filtroSecao.has(s.ns))
              .map((s) => ({ mun: m.cd, nome: nomeMunicipio(m.nm), zona: z.cd, sec: s.ns, principal: s.nsp })),
          ),
      ),
  );
  for (const s of fila)
    if (filtroSecao && s.principal) log(`[${uf}] ${s.nome} ${s.zona}/${s.sec} é agregada: o log dela está em ${s.zona}/${s.principal}.dat`);
  if (!fila.length) continue;

  const contagem = {};
  const inicio = Date.now();
  let proximo = 0, feitos = 0;
  log(`[${uf}] início: ${fila.length} seções`);
  await Promise.all(
    Array.from({ length: Number(args.workers) }, async () => {
      while (proximo < fila.length) {
        const s = fila[proximo++];
        let status;
        for (let tentativa = 1; !status; tentativa++) {
          try {
            status = await baixarSecao(uf, s);
          } catch (e) {
            await appendFile("erros.txt", `${new Date().toISOString()} ${uf} ${s.nome} ${s.zona}/${s.sec} tentativa ${tentativa}: ${e.message}\n`);
            if (tentativa >= 4) {
              status = "erro";
              log(`[${uf}] ERRO definitivo ${s.nome} ${s.zona}/${s.sec}: ${e.message}`);
            } else await sleep(5000 * tentativa); // erro costuma ser o TSE segurando conexões: recua antes de tentar de novo
          }
        }
        contagem[status] = (contagem[status] ?? 0) + 1;
        if (++feitos % 1000 === 0) log(`[${uf}] ${feitos}/${fila.length} ${JSON.stringify(contagem)}`);
      }
    }),
  );
  log(`[${uf}] fim em ${((Date.now() - inicio) / 60000).toFixed(1)} min: ${JSON.stringify(contagem)}`);
}
if (filtroMun || filtroZona || filtroSecao)
  log(`filtros: município=${args.mun ?? "todos"} zona=${args.zona ?? "todas"} seção=${args.secao ?? "todas"}`);
log("download concluído");
