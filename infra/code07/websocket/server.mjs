import { createServer } from 'node:http';
import { WebSocketServer } from 'ws';

const server = createServer((request, response) => {
  // Compose dùng endpoint này để chờ tiến trình sẵn sàng trước khi bật proxy TLS.
  response.writeHead(request.url === '/health' ? 200 : 404).end();
});

// Giới hạn đường dẫn và kích thước dữ liệu cho dịch vụ echo thử nội bộ.
const sockets = new WebSocketServer({ server, path: '/__code07/ws', maxPayload: 1024 });
sockets.on('connection', (socket) => {
  socket.on('error', (error) => console.error(`CODE-07 WebSocket: ${error.message}`));
  // Trả đúng dữ liệu về kết nối đã gửi để smoke test kiểm tra cả hai chiều.
  socket.on('message', (data, binary) => socket.send(data, { binary }));
});

server.listen(8081, '0.0.0.0');
