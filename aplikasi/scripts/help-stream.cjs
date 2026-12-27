'use strict';
const http = require('node:http');
const fs = require('node:fs');
const crypto = require('node:crypto');
const path = require('node:path');

const key = fs.readFileSync(path.join(__dirname,'../storage/app/private/help-stream.key'),'utf8').trim();
if(!/^[a-f0-9]{64}$/.test(key)) throw new Error('Invalid local stream key');
const origins = new Set(['http://127.0.0.1:8000','http://127.0.0.1:8001','http://localhost:8000','http://localhost:8001']);
const clients = new Set();
function token(req,purpose) {
    try {
        const auth = req.headers.authorization || '';
        if(auth.length > 1500 || !auth.startsWith('Bearer ')) return null;
        const parts=auth.slice(7).split('.');
        if(parts.length!==2 || !/^[a-f0-9]{64}$/.test(parts[1])) return null;
        const expected=crypto.createHmac('sha256',key).update(parts[0]).digest();
        const supplied=Buffer.from(parts[1],'hex');
        if(supplied.length!==expected.length || !crypto.timingSafeEqual(supplied,expected)) return null;
        const data=JSON.parse(Buffer.from(parts[0],'base64url').toString('utf8'));
        const now=Math.floor(Date.now()/1000);
        if(data.purpose!==purpose||!Number.isSafeInteger(data.exp)||data.exp<=now||data.exp>now+80||
           !/^[a-f0-9]{64}$/.test(data.instance)||!Number.isSafeInteger(data.community)||data.community<1||
           !(data.resident===null||Number.isSafeInteger(data.resident)&&data.resident>0)) return null;
        if(purpose==='notify' && data.resident===null) return null;
        return data;
    } catch { return null; }
}
function send(client,event) {
    if(client.res.destroyed||client.res.writableEnded)return;
    if(!client.res.write('event: '+event+'\ndata: {}\n\n')) client.res.end();
}
const server=http.createServer((req,res)=>{
    const route=req.url;
    const origin=req.headers.origin;
    res.setHeader('Cache-Control','no-store');
    if(route==='/stream') {
        if(!origins.has(origin)){res.writeHead(403).end();return;}
        res.setHeader('Access-Control-Allow-Origin',origin);
        res.setHeader('Vary','Origin');
        if(req.method==='OPTIONS'){res.writeHead(204,{'Access-Control-Allow-Headers':'Authorization','Access-Control-Allow-Methods':'GET, OPTIONS','Access-Control-Max-Age':'300'}).end();return;}
        if(req.method!=='GET'){res.writeHead(405).end();return;}
        const grant=token(req,'stream');
        if(!grant){res.writeHead(401).end();return;}
        if(clients.size>=40){res.writeHead(503).end();return;}
        res.writeHead(200,{'Content-Type':'text/event-stream; charset=utf-8','Connection':'keep-alive','X-Accel-Buffering':'no'});
        res.flushHeaders();
        const client={res,grant};
        clients.add(client);
        const expiry=setTimeout(()=>res.end(),Math.max(0,grant.exp*1000-Date.now()));
        res.on('close',()=>{clearTimeout(expiry);clients.delete(client);});
        send(client,'ready');return;
    }
    if(route==='/notify'&&req.method==='POST'){
        const grant=token(req,'notify');
        if(!grant){res.writeHead(401).end();return;}
        req.resume();
        for(const c of clients) {
            if(c.grant.instance===grant.instance&&c.grant.community===grant.community&&
                (c.grant.resident===null||c.grant.resident===grant.resident)&&c.grant.exp>Math.floor(Date.now()/1000)) send(c,'change');
        }
        res.writeHead(204).end();return;
    }
    if(route==='/health'&&req.method==='GET'&&!origin){res.writeHead(200,{'Content-Type':'text/plain'}).end('local help stream');return;}
    res.writeHead(404).end();
});
const heartbeat=setInterval(()=>{for(const client of clients) send(client,'ping')},10000);
server.listen(8765,'127.0.0.1',()=>console.log('Help stream listening locally'));
server.on('close',()=>clearInterval(heartbeat));
