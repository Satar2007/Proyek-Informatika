const {test}=require('node:test');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const vm=require('node:vm');

// Exercise the actual registered module without a live server or database.
const blade=readFileSync(join(__dirname,'../../resources/views/components/smart-assistant.blade.php'),'utf8');
const source=readFileSync(join(__dirname,'../../resources/js/jimny-smart-assistant.js'),'utf8');
const moduleSource=source.replace('export function registerSmartAssistantComponents','function registerSmartAssistantComponents');
const line=(type,text='')=>JSON.stringify({type,text})+'\n';
const ndjson=(...events)=>new Response(events.join(''),{headers:{'Content-Type':'application/x-ndjson; charset=utf-8'}});
const json=(data)=>new Response(JSON.stringify(data),{headers:{'Content-Type':'application/json'}});
async function run(response){
    const context=vm.createContext({AbortController,TextDecoder,TextEncoder,setTimeout,clearTimeout,
        window:{},document:{querySelector:()=>({content:'test-token'})},fetch:async()=>response});
    const state=vm.runInContext(moduleSource+'\ncreateSmartAssistant()',context);
    state.canAnalytics=true; state.routes={chat:'/smart-assistant/ai-chat'}; state.scroll=()=>{};
    await state.ask('Pertanyaan uji');
    assert.equal(state.loading,false);
    assert.equal(state.streamingReply,false);
    assert.equal(state.messages.length,2);
    return {state,reply:state.messages[1]};
}

test('JSA rendering uses Alpine text bindings, not HTML bindings',()=>{
    assert.match(blade,/x-text="message\.text"/);
    assert.match(blade,/x-text="message\.label"/);
    assert.doesNotMatch(blade,/x-html\s*=/);
});
test('valid stream preserves split UTF-8 and literal markup without claiming verification',async()=>{
    const content='<img src=x onerror=alert(1)> kopi ☕';
    const bytes=new TextEncoder().encode(line('delta',content)+line('done'));
    const stream=new ReadableStream({start(c){for(const byte of bytes)c.enqueue(Uint8Array.of(byte));c.close();}});
    const {state,reply}=await run(new Response(stream,{headers:{'Content-Type':'application/x-ndjson'}}));
    assert.equal(reply.text,content);
    assert.equal(state.aiStatus,'local');
    assert.match(reply.label,/belum terverifikasi/);
});
test('truncated, malformed, unknown and empty streams fail closed',async()=>{
    for(const response of [ndjson(line('delta','parsial')),ndjson(line('delta','parsial'),'{bad}\n'),ndjson(line('unexpected','abc')),ndjson(line('done')),ndjson('{"type":"delta","text":12}\n')]){
        const {state,reply}=await run(response);
        assert.equal(state.aiStatus,'error');
        assert.match(reply.text,/gagal atau tidak lengkap/);
    }
});
test('fallback and error are terminal without a separate done event',async()=>{
    const fallback=await run(ndjson(line('fallback','Jawaban cadangan')));
    assert.equal(fallback.state.aiStatus,'fallback');
    assert.equal(fallback.reply.text,'Jawaban cadangan');
    const busy=await run(ndjson(line('error','AI sibuk')));
    assert.equal(busy.state.aiStatus,'error');
    assert.equal(busy.reply.text,'AI sibuk');
    const partial=await run(ndjson(line('delta','parsial'),line('error','Terputus')));
    assert.match(partial.reply.text,/Jawaban belum selesai/);
    assert.equal(partial.state.aiStatus,'error');
});
test('events after terminal and mixed fallback are rejected',async()=>{
    for(const response of [ndjson(line('delta','ok'),line('done'),line('delta','extra')),ndjson(line('delta','parsial'),line('fallback','cadangan'))]){
        const {state}=await run(response);
        assert.equal(state.aiStatus,'error');
    }
});
test('buffer and displayed answer limits reject oversized payloads',async()=>{
    for(const response of [ndjson(line('delta','x'.repeat(256*1024+1)),line('done')),ndjson('x'.repeat(2*1024*1024+1)),json({answer:'x'.repeat(256*1024+1)})]){
        const {state,reply}=await run(response);
        assert.equal(state.aiStatus,'error');
        assert.ok(reply.text.length<=256*1024);
    }
});
test('JSON source labels require matching engine and metadata',async()=>{
    for(const [data,status] of [
        [{engine:'ollama:test',answer_verified:true},'local'],
        [{engine:'calculator:explicit_change',source:'user_hypothetical',calculation_verified:true},'calculated'],
        [{engine:'pos_query:cashier_today',source:'pos_database',answer_verified:true},'verified'],
        [{engine:'calculator:pos_period_change',source:'pos_database',answer_verified:true},'comparison'],
        [{engine:'pos_query:cashier_today',answer_verified:true},'unknown'],
        [{engine:'ollama:test',fallback:true},'fallback'],
    ]){
        const {state}=await run(json({answer:'Jawaban',...data}));
        assert.equal(state.aiStatus,status);
    }
});
test('live POS fact labels require the exact engine and verified database metadata',async()=>{
    const metadata={source:'pos_database',answer_verified:true,data_source_verified:true};
    for(const engine of ['pos_query:owner_today','pos_query:menu_stock','pos_query:top_menu_7d']){
        const good=await run(json({answer:'Data POS',engine,...metadata}));
        assert.equal(good.state.aiStatus,'verified');
        assert.equal(good.reply.label,'Data POS Terverifikasi');
        for(const overrides of [{answer_verified:false},{data_source_verified:false},{data_source_verified:null},{source:'user_hypothetical'},{source:null}]){
            const bad=await run(json({answer:'Data belum terverifikasi',engine,...metadata,...overrides}));
            assert.equal(bad.state.aiStatus,'unknown');
            assert.notEqual(bad.reply.label,'Data POS Terverifikasi');
        }
        const fallback=await run(json({answer:'Cadangan',engine,...metadata,fallback:true}));
        assert.equal(fallback.state.aiStatus,'fallback');
    }
    for(const engine of ['pos_query:unknown','pos_query:owner_today_extra','ollama:test']){
        const result=await run(json({answer:'Jawaban',engine,...metadata}));
        assert.equal(result.state.aiStatus,engine==='ollama:test'?'local':'unknown');
    }
});
test('Owner report and brand text avoid known mojibake sequences',()=>{
    const owner=readFileSync(join(__dirname,'../../public/js/jimny-owner-v20.js'),'utf8');
    const layout=readFileSync(join(__dirname,'../../resources/views/layouts/app.blade.php'),'utf8');
    for(const text of [owner,layout]) assert.doesNotMatch(text,/Â·|â€“|â€”|â€¦/u);
    assert.ok(owner.includes('POS '+String.raw`\u00B7`));
    assert.ok(owner.includes(String.raw`\u2013`));
    assert.ok(layout.includes('GOOD COFFEE &middot; BETTER MOOD'));
    assert.match(blade,/jimny-owner-v20\.js[^\n]*\?v=20\.0\.1/);
});
test('invalid JSON, HTML responses and HTTP failure recover the input state',async()=>{
    for(const response of [json({answer:{text:'bad'}}),json(null),new Response('<html>error</html>',{headers:{'Content-Type':'text/html'}}),new Response('',{status:500})]){
        assert.equal((await run(response)).state.aiStatus,'error');
    }
    const limited=await run(new Response('',{status:429,headers:{'Retry-After':'5'}}));
    assert.match(limited.reply.text,/5 detik/);
    const unavailable=await run(new Response('',{status:503}));
    assert.match(unavailable.reply.text,/belum tersedia/);
});
test('non-stream browser fallback uses the same terminal rules',async()=>{
    const legacy={ok:true,status:200,headers:new Headers({'Content-Type':'application/x-ndjson'}),text:async()=>line('delta','ok')+line('done')};
    assert.equal((await run(legacy)).state.aiStatus,'local');
    legacy.text=async()=>line('delta','incomplete');
    assert.equal((await run(legacy)).state.aiStatus,'error');
});

test('named JSA and QRIS providers register before Alpine starts and Blade uses literal bindings',()=>{
    const entry=readFileSync(join(__dirname,'../../resources/js/app.js'),'utf8');
    for(const name of ['registerSmartAssistantComponents','registerQrisComponents']) assert.ok(entry.indexOf(name+'(Alpine)')<entry.indexOf('Alpine.start()') && entry.includes(name+'(Alpine)'));
    const qris=readFileSync(join(__dirname,'../../resources/views/payment/qris.blade.php'),'utf8');
    for(const [html,provider] of [[blade,'jimnySmartAssistant'],[qris,'jimnyQris']]){
        assert.ok(html.includes('x-data="'+provider+'"'));
        assert.doesNotMatch(html,/<script\s+nonce=/);
        assert.doesNotMatch(html,/\bx-init=/);
        for(const m of html.matchAll(/\s(?:x-(?:data|show|text|model)|@[\w.-]+|:[\w.-]+)="([^"]+)"/g)) assert.match(m[1],/^[\w.]+$/);
    }
    assert.match(blade,/data-chat-url="\{\{ route\('smart-assistant.ai-chat'\) \}\}"/);
    assert.match(qris,/data-transaction-code="\{\{ \$payment->transaction->kode_transaksi \}\}"/);
});

test('JSA getters and named actions preserve role presentation, input and question text',async()=>{
    const providers={};
    vm.runInNewContext(moduleSource+'\nregisterSmartAssistantComponents(Alpine)',{Alpine:{data:(name,factory)=>providers[name]=factory}});
    const s=providers.jimnySmartAssistant();
    assert.equal(s.cashierMode,true); assert.equal(s.sendDisabled,true);
    s.input='Uji'; s.insights=['a','b','c']; assert.equal(s.sendDisabled,false); assert.equal(s.hasMoreInsights,true);
    assert.equal(s.cashierInsights,true); s.canAnalytics=true; assert.equal(s.cashierInsights,false);
    s.toggleInsights(); assert.equal(s.insightsToggleLabel,'Ringkas insight'); assert.equal(s.insightsExpanded,'true');
    const calls=[]; s.ask=async text=>calls.push(text); s.setActiveTab=tab=>s.activeTab=tab;
    await s.askStock(); await s.submitQuestion(); s.selectAnalytics();
    assert.deepEqual(calls,['Stok apa yang perlu direstock?','Uji']); assert.equal(s.analyticsSelected,'true');
    const row=providers.jimnySmartMessage(); row.message={role:'user'}; assert.equal(row.messageRowClass,'is-user'); row.message.role='bot'; assert.equal(row.messageBubbleClass,'smart-bot');
    const insight=providers.jimnySmartInsight(); insight.index=2; insight.showAllInsights=false; assert.equal(insight.insightShown,false); insight.showAllInsights=true; assert.equal(insight.insightShown,true);
});

function qrisMock({data={},reply={status:'paid',success:true},confirmed=true}={}){
    const source=readFileSync(join(__dirname,'../../resources/js/jimny-qris-components.js'),'utf8').replace('export function registerQrisComponents','function registerQrisComponents');
    const timers=new Map(), calls=[], dialogs=[]; let next=0;
    const window={location:{href:''}};
    const context={window,document:{querySelector:()=>({content:'test-token'})},
        Swal:{fire:async options=>{dialogs.push(options);return {isConfirmed:confirmed};}},
        fetch:async(url,options)=>{calls.push({url,options});return {ok:true,json:async()=>reply};},
        setInterval:(fn,ms)=>{timers.set(++next,{fn,ms});return next;},clearInterval:id=>timers.delete(id),console};
    const state=vm.runInNewContext(source+'\ncreateQris()',context);
    state.$el={dataset:{paymentId:'7',transactionId:'11',expiredAt:new Date(Date.now()+60000).toISOString(),transactionCode:'<img src=x onerror=alert(1)>',totalLabel:'12.000',...data}};
    state.init();return {state,timers,calls,dialogs,window};
}
test('QRIS initializes timers once, fails closed for invalid identifiers and cleans up on destruction',()=>{
    const {state,timers}=qrisMock();assert.equal(timers.size,2);state.init();assert.equal(timers.size,2);state.destroy();assert.equal(timers.size,0);
    const bad=qrisMock({data:{paymentId:'x'}});assert.equal(bad.state.status,'failed');assert.equal(bad.state.confirmDisabled,true);assert.equal(bad.timers.size,0);
});
test('QRIS polling preserves CSRF, status and receipt navigation',async()=>{
    const {state,timers,calls,window}=qrisMock();const poll=[...timers.values()].find(t=>t.ms===3000);
    await poll.fn();assert.equal(calls[0].url,'/payment/check/7');assert.equal(calls[0].options.headers['X-CSRF-TOKEN'],'test-token');assert.equal(state.status,'paid');assert.equal(timers.size,0);assert.equal(window.location.href,'/payment/struk/7');
});
test('QRIS confirmation escapes transaction text and cancellation does not issue a request',async()=>{
    const {state,calls,dialogs}=qrisMock({confirmed:false});await state.konfirmasiBayar();await state.batalkanTransaksi();
    assert.equal(calls.length,0);for(const d of dialogs){assert.ok(d.html.includes('&lt;img src=x onerror=alert(1)&gt;'));assert.ok(!d.html.includes('<img'));}
});
test('QRIS confirmed payment and cancellation preserve POST routes and terminal state',async()=>{
    for(const [method,url,status] of [['konfirmasiBayar','/payment/success/7','paid'],['batalkanTransaksi','/transaksi/11/cancel','cancelled']]){
        const {state,calls,timers}=qrisMock();await state[method]();assert.equal(calls.length,1);assert.equal(calls[0].url,url);assert.equal(calls[0].options.method,'POST');assert.equal(calls[0].options.headers['X-CSRF-TOKEN'],'test-token');assert.equal(state.status,status);assert.equal(timers.size,0);
    }
});
