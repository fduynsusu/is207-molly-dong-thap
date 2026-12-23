import crypto from 'node:crypto';
import { createServer } from 'node:http';
import { WebSocketServer } from 'ws';

const secret = process.env.CODE20_WS_SECRET || 'aquafish-code20-local-secret';
const latest = new Map();
const clients = new Set();
const base64url = (value) => Buffer.from(value).toString('base64url');

function verifyToken(token) {
  if (!token || typeof token !== 'string') return null;
  const [encoded, supplied] = token.split('.');
  if (!encoded || !supplied) return null;
  const expected = base64url(crypto.createHmac('sha256', secret).update(encoded).digest());
  if (supplied.length !== expected.length || !crypto.timingSafeEqual(Buffer.from(supplied), Buffer.from(expected))) return null;
  let payload;
  try { payload = JSON.parse(Buffer.from(encoded, 'base64url').toString('utf8')); } catch { return null; }
  if (!payload.exp || payload.exp < Math.floor(Date.now() / 1000) || !Array.isArray(payload.channels)) return null;
  return payload;
}

function allowed(event, client) { return event.channels.some((channel) => client.channels.has(channel)); }
function send(client, event, kind = 'notification') {
  if (client.socket.readyState === 1 && allowed(event, client)) {
    client.socket.send(JSON.stringify({ type: kind, ...event }));
  }
}

const server = createServer((request, response) => {
  const url = new URL(request.url, 'http://127.0.0.1');
  if (url.pathname === '/health') return response.writeHead(200).end('ok');
  if (url.pathname === '/__code20/publish' && request.method === 'POST') {
    if (request.headers['x-code20-secret'] !== secret) return response.writeHead(403).end('forbidden');
    let body = '';
    request.setEncoding('utf8');
    request.on('data', (chunk) => { body += chunk; });
    request.on('end', () => {
      try {
        const event = JSON.parse(body);
        if (!event.event_key || !Array.isArray(event.channels)) throw new Error('invalid event');
        latest.set(event.event_key, event);
        for (const client of clients) send(client, event);
        response.writeHead(202, { 'content-type': 'application/json' }).end('{"accepted":true}');
      } catch { response.writeHead(400).end('invalid event'); }
    });
    return;
  }
  response.writeHead(404).end();
});

const sockets = new WebSocketServer({ server, path: '/__code07/ws', maxPayload: 4096 });
sockets.on('connection', (socket, request) => {
  const token = new URL(request.url, 'http://127.0.0.1').searchParams.get('token');
  const identity = verifyToken(token);
  if (!identity) return socket.close(1008, 'unauthorized');
  const client = { socket, channels: new Set(identity.channels), alive: true };
  clients.add(client);
  socket.on('pong', () => { client.alive = true; });
  socket.on('error', (error) => console.error(`CODE-20 WebSocket: ${error.message}`));
  socket.on('close', () => clients.delete(client));
  socket.send(JSON.stringify({ type: 'ready', channels: [...client.channels], server_time: new Date().toISOString() }));
  for (const event of latest.values()) send(client, event, 'snapshot');
});

setInterval(() => {
  for (const client of clients) {
    if (!client.alive) { client.socket.terminate(); clients.delete(client); continue; }
    client.alive = false;
    client.socket.ping();
  }
}, 30000).unref();

server.listen(8081, '0.0.0.0');
