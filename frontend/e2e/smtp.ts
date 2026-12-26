import { createServer, type Socket } from 'node:net';

export interface ReceivedEmail { from: string; to: string; raw: string; text: string }

const decode = (value: string) => value.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, hex: string) => String.fromCharCode(parseInt(hex, 16)));

/** A small real SMTP server on this computer. It checks the login and keeps every message it receives. */
export async function startSmtp(username: string, password: string) {
  const inbox: ReceivedEmail[] = [];
  const state = { rejectRecipients: false };
  const server = createServer((socket: Socket) => {
    let buffer = '', data = false, authenticated = false, from = '', to = '', body = '';
    let ask: ((line: string) => void) | null = null;
    const say = (line: string) => socket.write(`${line}\r\n`);
    const judge = (user: string, pass: string) => {
      authenticated = user === username && pass === password;
      say(authenticated ? '235 2.7.0 Accepted' : '535 5.7.8 Username and Password not accepted');
    };
    const base64 = (value: string) => Buffer.from(value, 'base64').toString();
    const command = (line: string) => {
      const upper = line.toUpperCase();
      if (upper.startsWith('EHLO')) return void socket.write('250-localhost\r\n250 AUTH LOGIN PLAIN\r\n');
      if (upper.startsWith('AUTH PLAIN')) {
        const [, user, pass] = base64(line.slice(11)).split('\0');
        return judge(user, pass);
      }
      if (upper.startsWith('AUTH LOGIN')) {
        say('334 VXNlcm5hbWU6');
        ask = (user) => { say('334 UGFzc3dvcmQ6'); ask = (pass) => { ask = null; judge(base64(user), base64(pass)); }; };
        return;
      }
      if (upper.startsWith('MAIL FROM')) { from = line.match(/<(.*?)>/)?.[1] ?? ''; return say(authenticated ? '250 OK' : '530 Authentication required'); }
      if (upper.startsWith('RCPT TO')) { to = line.match(/<(.*?)>/)?.[1] ?? ''; return say(state.rejectRecipients ? '550 5.1.1 No such user' : '250 OK'); }
      if (upper === 'DATA') { data = true; body = ''; return say('354 Go ahead'); }
      if (upper === 'QUIT') { say('221 Bye'); return void socket.end(); }
      return say('250 OK');
    };
    say('220 localhost ESMTP');
    socket.on('error', () => undefined);
    socket.on('data', (chunk) => {
      buffer += chunk.toString('latin1');
      for (let end = buffer.indexOf('\r\n'); end >= 0; end = buffer.indexOf('\r\n')) {
        const line = buffer.slice(0, end);
        buffer = buffer.slice(end + 2);
        if (data) {
          if (line === '.') { data = false; inbox.push({ from, to, raw: body, text: decode(body) }); say('250 Queued'); }
          else body += `${line.replace(/^\.\./, '.')}\r\n`;
        } else if (ask) ask(line);
        else command(line);
      }
    });
  });
  await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
  const address = server.address();
  if (!address || typeof address === 'string') throw new Error('The SMTP server has no port.');

  return { port: address.port, inbox, state, stop: () => new Promise((resolve) => server.close(resolve)) };
}
