import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { get } from 'node:https';
import { once } from 'node:events';
import WebSocket from 'ws';

const args = process.argv.slice(2);
const local = args.length === 0;
if (!local && (
  args.length !== 2
  || URL.parse(args[0])?.protocol !== 'https:'
  || URL.parse(args[1])?.protocol !== 'wss:'
)) {
  console.error('Usage: node smoke.mjs [https://host/health wss://host/echo-path]');
  process.exit(1);
}

const [httpsUrl, wssUrl] = local
  ? ['https://code07.test:8443/health', 'wss://code07.test:8443/__code07/ws']
  : args;
const tlsOptions = local ? { ca: readFileSync(0, 'utf8') } : {};

async function checkEcho(url, options) {
  // Chuỗi mới mỗi lần chạy để xác nhận máy chủ trả về chính dữ liệu vừa gửi.
  const challenge = `CODE-07 ${randomUUID()}`;
  const socket = new WebSocket(url, { ...options, handshakeTimeout: 5000 });
  const signal = AbortSignal.timeout(5000);
  // Giữ handler khi đóng socket sau timeout. once() vẫn chuyển lỗi kết nối thành test fail.
  socket.on('error', () => {});
  try {
    await once(socket, 'open', { signal });
    const response = once(socket, 'message', { signal });
    socket.send(challenge);
    const [data, binary] = await response;
    if (binary || data.toString() !== challenge) throw new Error(`Echo sai từ ${url}`);
    console.log(`WebSocket echo OK: ${url} / ${challenge}`);
  } finally {
    socket.close();
  }
}

if (local) await checkEcho('ws://127.0.0.1:8081/__code07/ws');

// /health chỉ trả 200 khi CodeIgniter truy vấn SELECT 1 thành công trên MySQL.
const health = await new Promise((resolve, reject) => {
  const request = get(httpsUrl, { ...tlsOptions, signal: AbortSignal.timeout(5000) }, (response) => {
    let body = '';
    response.setEncoding('utf8');
    response.on('data', (chunk) => { body += chunk; });
    response.on('error', reject);
    response.on('end', () => resolve({ statusCode: response.statusCode, body }));
  });
  request.on('error', reject);
});
// CodeIgniter có thể định dạng JSON nhiều dòng trong môi trường development.
if (health.statusCode !== 200 || JSON.parse(health.body)?.status !== 'ok') {
  throw new Error(`HTTPS health lỗi: HTTP ${health.statusCode} ${health.body}`);
}
console.log(`HTTPS + MySQL OK: ${httpsUrl} / HTTP ${health.statusCode} {"status":"ok"}`);

await checkEcho(wssUrl, tlsOptions);
