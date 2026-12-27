(() => {
    'use strict';
    const widget = document.querySelector('[data-help-live][data-ticket-url]');
    if (!widget || !window.ReadableStream || !window.AbortController) return;
    let controller, retry, watchdog, running=false, stopped=false, connected=false;
    const emit = (name,detail) => document.dispatchEvent(new CustomEvent(name,{detail}));
    const state = (value) => {
        if(connected!==value){connected=value;emit('pw:help-stream',{connected:value});}
    };
    const arm = () => {clearTimeout(watchdog);watchdog=setTimeout(()=>controller?.abort(),16000);};
    async function connect(){
        if(running||stopped||document.hidden)return;
        running=true;controller=new AbortController();arm();
        try {
            const ticketResponse=await fetch(widget.dataset.ticketUrl,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:controller.signal});
            if([401,403,404].includes(ticketResponse.status)||ticketResponse.redirected){stopped=true;return;}
            if(!ticketResponse.ok)throw new Error('ticket failed');
            const grant=await ticketResponse.json();
            if(!grant.available||grant.url!=='http://127.0.0.1:8765/stream'||typeof grant.ticket!=='string')throw new Error('stream unavailable');
            const streamResponse=await fetch(grant.url,{credentials:'omit',cache:'no-store',headers:{Authorization:'Bearer '+grant.ticket},signal:controller.signal});
            if(!streamResponse.ok||!streamResponse.body)throw new Error('stream failed');
            const reader=streamResponse.body.getReader(), decoder=new TextDecoder();
            let buffer='';
            while(!stopped&&!document.hidden){
                const {value,done}=await reader.read();if(done)break;
                arm();buffer+=decoder.decode(value,{stream:true});
                if(buffer.length>65536)throw new Error('invalid stream');
                let marker;
                while((marker=buffer.indexOf('\n\n'))!==-1){
                    const frame=buffer.slice(0,marker);buffer=buffer.slice(marker+2);
                    if(frame.startsWith('event: ready\n'))state(true);
                    if(frame.startsWith('event: change\n')||frame.startsWith('event: ping\n'))emit('pw:help-changed');
                }
            }
        }catch{ /* regular fallback polling remains available */ }
        finally{
            clearTimeout(watchdog);
            running=false;state(false);
            if(!stopped&&!document.hidden)retry=setTimeout(connect,3000);
        }
    }
    document.addEventListener('visibilitychange',()=>{clearTimeout(retry);if(document.hidden)controller?.abort();else connect();});
    document.addEventListener('pw:help-stop',()=>{stopped=true;clearTimeout(retry);controller?.abort();});
    connect();
})();
