const {test}=require('node:test');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const vm=require('node:vm');

// Exercise the actual Blade component method, without a live server or database.
const blade=readFileSync(join(__dirname,'../../resources/views/components/smart-assistant.blade.php'),'utf8');
const start=blade.indexOf('async ask(text){');
const end=blade.indexOf('\n        scroll(){',start);
assert.ok(start>=0 && end>start);
const method=blade.slice(start,end).trim().replace(/,$/,'').replace("{{ route('smart-assistant.ai-chat') }}",'/smart-assistant/ai-chat');
const line=(type,text='')=>JSON.stringify({type,text})+'\n';
const ndjson=(...events)=>new Response(events.join(''),{headers:{'Content-Type':'application/x-ndjson; charset=utf-8'}});
const json=(data)=>new Response(JSON.stringify(data),{headers:{'Content-Type':'application/json'}});
async function run(response){
    const context=vm.createContext({AbortController,TextDecoder,TextEncoder,setTimeout,clearTimeout,
        window:{},document:{querySelector:()=>({content:'test-token'})},fetch:async()=>response});
    const ask=vm.runInContext('({'+method+'}).ask',context);
    const state={messages:[],input:'',loading:false,streamingReply:false,canAnalytics:true,scroll(){}};
    await ask.call(state,'Pertanyaan uji');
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
