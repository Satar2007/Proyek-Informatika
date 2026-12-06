function createSmartAssistant(){
    return {
        allowProactive: false, userId: '', routes: {},
        open:false, loading:false, streamingReply:false, input:'', messages:[], aiStatus:'idle', aiStatusText:'Menunggu AI', insights:[], proactiveVisible:false, currentInsight:'', proactiveTimer:null, proactiveDismissed:false,
        activeTab:'chat', showAllInsights:false, showAllHours:false, savedBodyOverflow:null,
        canAnalytics: false,
        analytics:null, analyticsLoading:false, analyticsError:'', analyticsDays:'30', analyticsMenu:'', analyticsMenus:[], trendHover:null,
        motionOn:false, motionObserver:null, motionFrame:null, motionStartFrame:null, animatedKpis:{},
        mlDecision:null, mlStatus:'idle', mlMessage:'', mlLoading:false, mlShowAll:false, mlDetailsOpen:false,
        dragging:false, moved:false, dragStartX:0, dragStartY:0, startLeft:0, startTop:0,
        left:null, top:null, suppressClick:false, panelStyle:{}, bubbleStyle:{}, rootStyle:{},
        initialized:false, hideTimer:null, refreshTimer:null, firstTimer:null, layoutObserver:null, viewportHandler:null, moveHandler:null, endHandler:null,
        // JIMNY_SMART_INSIGHT_V14: smart cadence (idle 30s, activity polling 5s)
        activityTimer:null, activitySnapshot:null, activityBusy:false, lastProactiveAt:0, insightCursor:0,
        get motionClass(){return {'j5-live':this.motionOn};},
        get proactiveShown(){return this.proactiveVisible && !this.open;},
        get draggingClass(){return {'is-dragging':this.dragging};},
        get closed(){return !this.open;},
        get panelClass(){return {'smart-v3-chat-only':!this.canAnalytics,'smart-v3-mobile-analytics':this.activeTab==='analytics'};},
        get statusClass(){return 'is-'+this.aiStatus;},
        get chatSelected(){return String(this.activeTab==='chat');},
        get analyticsSelected(){return String(this.activeTab==='analytics');},
        get chatTabClass(){return {'is-active':this.activeTab==='chat'};},
        get analyticsTabClass(){return {'is-active':this.activeTab==='analytics'};},
        get cashierMode(){return !this.canAnalytics;},
        get cashierInsights(){return this.insights.length>0 && !this.canAnalytics;},
        get insightsClass(){return {'is-expanded':this.showAllInsights};},
        get hasMoreInsights(){return this.insights.length>2;},
        get insightsExpanded(){return String(this.showAllInsights);},
        get insightsToggleLabel(){return this.showAllInsights?'Ringkas insight':'Lihat semua ('+this.insights.length+')';},
        get typingShown(){return this.loading && !this.streamingReply;},
        get sendDisabled(){return this.loading || !this.input.trim();},
        closeIfOpen(){if(this.open)this.closePanel();},
        selectChat(){this.setActiveTab('chat');},
        selectAnalytics(){this.setActiveTab('analytics');},
        toggleInsights(){this.showAllInsights=!this.showAllInsights;},
        askStock(){return this.ask('Stok apa yang perlu direstock?');},
        askBestMenu(){return this.ask('Menu paling laku?');},
        askRevenue(){return this.ask('Berapa penjualan pada periode laporan ini?');},
        askForecast(){return this.ask('Prediksi penjualan minggu depan');},
        askPriority(){return this.ask('Apa prioritas owner berdasarkan periode laporan ini?');},
        submitQuestion(){return this.ask(this.input);},
        async init(){
            if(this.initialized)return;
            this.initialized=true;
            const data=this.$el.dataset;
            this.allowProactive=data.allowProactive==='true';
            this.canAnalytics=data.canAnalytics==='true';
            this.userId=data.userId;
            this.routes={insights:data.insightsUrl, decisions:data.decisionsUrl, chat:data.chatUrl};
            this.restorePosition();
            this.applyPosition();
            this.viewportHandler=()=>{this.clampPosition();this.applyPosition();this.positionPanel();this.positionBubble();};
            this.moveHandler=e=>this.dragMove(e);
            this.endHandler=()=>this.endDrag();
            window.addEventListener('resize',this.viewportHandler);
            window.visualViewport?.addEventListener('resize',this.viewportHandler);
            window.visualViewport?.addEventListener('scroll',this.viewportHandler);
            window.addEventListener('pointermove',this.moveHandler);
            window.addEventListener('pointerup',this.endHandler);
            window.addEventListener('pointercancel',this.endHandler);
            this.$nextTick(()=>{
                if(window.ResizeObserver){
                    this.layoutObserver=new ResizeObserver(()=>{this.positionBubble();this.positionPanel();});
                    this.layoutObserver.observe(this.$refs.bubble);
                    this.layoutObserver.observe(this.$refs.panel);
                }
            });
            try{
                const response = await fetch(this.routes.insights, {headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
                if(response.ok){
                    const data=await response.json();
                    this.insights=data.messages||[];
                    this.prepareProactiveInsight();
                }
            }catch(e){}
            // V14: cek perubahan POS dengan respons ringan setiap 5 detik.
            // Jangan munculkan notifikasi hanya karena polling ini berjalan.
            this.activityTimer=setInterval(()=>this.pollBusinessActivity(),5000);
            this.pollBusinessActivity();
            // Cadangan: ringkasan POS biasa tetap disegarkan setiap 60 detik.
            this.refreshTimer=setInterval(()=>this.refreshInsights(),60000);
        },
        async refreshInsights(){
            try{
                const response = await fetch(this.routes.insights, {headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest','Cache-Control':'no-cache'}});
                if(response.ok){
                    const data=await response.json();
                    this.insights=data.messages||[];
                    if(!this.proactiveTimer)this.prepareProactiveInsight();
                }
            }catch(e){}
        },
        prepareProactiveInsight(){
            if(!this.allowProactive || !this.insights.length || this.proactiveTimer)return;
            // Satu insight pertama baru muncul setelah 30 detik.
            // Timer idle akan di-reset ketika aktivitas penting terdeteksi.
            this.scheduleIdleInsight();
        },
        scheduleIdleInsight(){
            clearTimeout(this.proactiveTimer);
            if(!this.allowProactive)return;
            this.proactiveTimer=setTimeout(()=>{
                this.proactiveTimer=null;
                if(this.insights.length){
                    const text=this.insights[this.insightCursor % this.insights.length];
                    this.insightCursor++;
                    this.showProactive(text,false);
                }
                // Jika pengguna sedang mengetik/membuka chat, coba lagi 30 detik nanti.
                if(!this.proactiveTimer)this.scheduleIdleInsight();
            },30000);
        },
        async pollBusinessActivity(){
            if(this.activityBusy || document.hidden)return;
            this.activityBusy=true;
            try{
                const response=await fetch(this.routes.insights+'?activity_only=1',{
                    headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest','Cache-Control':'no-cache'},
                    cache:'no-store'
                });
                if(!response.ok)return;
                const data=await response.json();
                const current={
                    transaction_key:String(data.transaction_key||''),
                    stock_key:String(data.stock_key||'')
                };
                const storageKey='jimnySmartInsightV14Activity_'+this.userId;
                let previous=this.activitySnapshot;
                if(!previous){
                    try{
                        const saved=JSON.parse(sessionStorage.getItem(storageKey)||'null');
                        if(saved && Number.isFinite(saved.savedAt) && Date.now()-saved.savedAt < 900000){
                            previous=saved;
                        }
                    }catch(e){}
                }
                this.activitySnapshot=current;
                try{sessionStorage.setItem(storageKey,JSON.stringify({...current,savedAt:Date.now()}));}catch(e){}
                if(!previous)return; // kunjungan pertama: tidak menganggap data lama sebagai kejadian baru.
                const transactionChanged=previous.transaction_key !== current.transaction_key && current.transaction_key;
                const stockChanged=previous.stock_key !== current.stock_key && current.stock_key;
                if(!transactionChanged && !stockChanged)return;
                await this.refreshInsights();
                let text='Ada pembaruan data POS. Lihat ringkasan terbaru di JIMNY.';
                if(transactionChanged){
                    const status=String(data.transaction_status||'').toLowerCase();
                    const payment=String(data.payment_status||'').toLowerCase();
                    if(status==='success' && payment==='paid'){
                        text=this.insights.find(m=>/transaksi sukses hari ini|hari ini tercatat/i.test(m))
                            || 'Ada transaksi berhasil dibayar. Ringkasan penjualan telah diperbarui.';
                    }else if(status==='expired'){
                        text='Pembayaran QRIS kedaluwarsa. Periksa detail transaksi untuk status terbaru.';
                    }else if(status==='cancelled' || status==='canceled'){
                        text='Ada transaksi dibatalkan. Periksa statusnya di riwayat transaksi.';
                    }else if(status==='pending'){
                        text='Ada transaksi menunggu pembayaran. Pastikan statusnya sebelum dianggap lunas.';
                    }else{
                        text='Ada perubahan status transaksi. Periksa riwayat transaksi terbaru.';
                    }
                }else if(stockChanged){
                    text='Ada perubahan stok menu. Cek persediaan terbaru jika diperlukan.';
                }
                // Peristiwa penting muncul tanpa menunggu siklus idle 30 detik;
                // jeda minimum 7 detik mencegah notifikasi bertubi-tubi.
                this.showProactive(text,true);
            }catch(e){}finally{this.activityBusy=false;}
        },
        showProactive(text,urgent=false){
            if(!this.allowProactive || this.open || this.dragging || document.hidden || !text)return false;
            const now=Date.now();
            if(this.lastProactiveAt && now-this.lastProactiveAt < (urgent?7000:29000))return false;
            clearTimeout(this.hideTimer);
            this.currentInsight=text;
            this.proactiveVisible=true;
            this.lastProactiveAt=now;
            this.$nextTick(()=>this.positionBubble());
            // 5 detik hanya durasi tampil, bukan interval kemunculan.
            this.hideTimer=setTimeout(()=>{this.proactiveVisible=false;},5000);
            this.scheduleIdleInsight();
            return true;
        },
        dismissProactive(){
            clearTimeout(this.hideTimer);
            this.proactiveVisible=false;
            this.lastProactiveAt=Date.now();
            this.scheduleIdleInsight();
        },
        openFromProactive(){
            this.dismissProactive();
            this.openPanel();
        },
        viewport(){
            const v=window.visualViewport;
            return {left:v?.offsetLeft||0,top:v?.offsetTop||0,width:v?.width||window.innerWidth,height:v?.height||window.innerHeight};
        },
        fitOverlay(width,height){
            const v=this.viewport(),margin=12,gap=12,size=66;
            const minX=v.left+margin,minY=v.top+margin;
            const maxX=Math.max(minX,v.left+v.width-width-margin),maxY=Math.max(minY,v.top+v.height-height-margin);
            const above=this.top-height-gap,below=this.top+size+gap;
            let x=this.left+size-width,y=above;
            if(above<minY){
                if(below+height<=v.top+v.height-margin)y=below;
                else {y=this.top+(size-height)/2;x=this.left+size+gap;
                    if(x+width>v.left+v.width-margin)x=this.left-width-gap;}
            }
            return {left:Math.max(minX,Math.min(x,maxX))+'px',top:Math.max(minY,Math.min(y,maxY))+'px',right:'auto',bottom:'auto'};
        },
        positionBubble(){
            if(!this.proactiveVisible || !this.$refs.bubble)return;
            const v=this.viewport(),width=Math.max(1,Math.min(310,v.width-24));
            const height=Math.min(this.$refs.bubble.offsetHeight||110,Math.max(1,v.height-24));
            this.bubbleStyle={...this.fitOverlay(width,height),width:width+'px',maxHeight:Math.max(1,v.height-24)+'px'};
        },
        prefersLessMotion(){
            return Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches);
        },
        animatedValue(key, value){
            if(value === null || value === undefined || value === '') return '—';
            const number=Number(value);
            if(!Number.isFinite(number)) return String(value);
            const animated=this.animatedKpis[key];
            return (Number.isFinite(animated)?animated:number).toLocaleString('id-ID');
        },
        cancelMotion(){
            this.motionObserver?.disconnect();this.motionObserver=null;
            if(this.motionFrame!==null)cancelAnimationFrame(this.motionFrame);
            if(this.motionStartFrame!==null)cancelAnimationFrame(this.motionStartFrame);
            this.motionFrame=null;this.motionStartFrame=null;
            this.motionOn=false;
        },
        runKpiMotion(){
            const summary=this.analytics?.summary;
            if(!summary || !this.open)return;
            const keys=['transactions','sold_qty','active_days'];
            const targets={};
            for(const key of keys){
                const value=Number(summary[key]);
                if(Number.isFinite(value) && value>=0)targets[key]=Math.round(value);
            }
            if(!Object.keys(targets).length)return;
            if(this.prefersLessMotion()){
                this.animatedKpis={...targets};return;
            }
            const initial={};
            for(const key of Object.keys(targets))initial[key]=0;
            this.animatedKpis=initial;
            let start=null;
            const duration=1100;
            const tick=(time)=>{
                if(!this.open)return;
                if(start===null)start=time;
                const progress=Math.min(1,(time-start)/duration);
                const eased=1-Math.pow(1-progress,4);
                const values={};
                for(const key of Object.keys(targets))values[key]=Math.round(targets[key]*eased);
                this.animatedKpis=values;
                if(progress<1)this.motionFrame=requestAnimationFrame(tick);
                else this.motionFrame=null;
            };
            this.motionFrame=requestAnimationFrame(tick);
        },
        runVisualMotion(){
            this.cancelMotion();
            if(!this.open)return;
            if(this.prefersLessMotion()){
                this.runKpiMotion();return;
            }
            this.$nextTick(()=>{
                if(!this.open)return;
                this.motionStartFrame=requestAnimationFrame(()=>{
                    this.motionStartFrame=null;
                    if(!this.open)return;
                    const dashboard=this.$refs.panel?.querySelector('.smart-v2-dashboard');
                    if(!dashboard){this.runKpiMotion();return;}
                    const elements=Array.from(dashboard.querySelectorAll('[data-j5-reveal]'));
                    // Use visible-on-failure fallback when observer is unavailable.
                    for(const el of elements)el.classList.remove('j5-in-view');
                    this.motionOn=true;
                    if(window.IntersectionObserver){
                        this.motionObserver=new IntersectionObserver(entries=>{
                            for(const entry of entries){
                                if(!entry.isIntersecting)continue;
                                entry.target.classList.add('j5-in-view');
                                this.motionObserver?.unobserve(entry.target);
                            }
                        },{root:dashboard,threshold:0.04,rootMargin:'0px 0px 40px 0px'});
                        elements.forEach((el,index)=>{
                            el.style.setProperty('--j5-delay',Math.min(index%4,3)*75+'ms');
                            this.motionObserver.observe(el);
                        });
                    }else elements.forEach(el=>el.classList.add('j5-in-view'));
                    this.runKpiMotion();
                });
            });
        },
        moveCardGlow(event){
            if(this.prefersLessMotion() || event.pointerType==='touch')return;
            const card=event.target.closest('.smart-v2-chart-card');
            if(!card)return;
            const r=card.getBoundingClientRect();
            card.style.setProperty('--j5-mouse-x',((event.clientX-r.left)/r.width*100).toFixed(1)+'%');
            card.style.setProperty('--j5-mouse-y',((event.clientY-r.top)/r.height*100).toFixed(1)+'%');
        },
        destroy(){
            this.cancelMotion();
            if(this.open)document.body.style.overflow=this.savedBodyOverflow ?? '';
            clearTimeout(this.proactiveTimer);clearInterval(this.refreshTimer);clearInterval(this.activityTimer);
            clearTimeout(this.firstTimer);clearTimeout(this.hideTimer);
            this.layoutObserver?.disconnect();
            window.removeEventListener('resize',this.viewportHandler);
            window.visualViewport?.removeEventListener('resize',this.viewportHandler);
            window.visualViewport?.removeEventListener('scroll',this.viewportHandler);
            window.removeEventListener('pointermove',this.moveHandler);
            window.removeEventListener('pointerup',this.endHandler);
            window.removeEventListener('pointercancel',this.endHandler);
        },
        restorePosition(){
            try{
                const saved=JSON.parse(localStorage.getItem('jimnySmartAssistantPosition')||'null');
                if(saved && Number.isFinite(saved.left) && Number.isFinite(saved.top)){ this.left=saved.left; this.top=saved.top; }
            }catch(e){}
            if(this.left===null){
                // Posisi awal: di layar kasir tombol diletakkan di tengah bawah area konten agar tidak menutup tombol pembayaran.
                const onPos=document.body.classList.contains('pos-screen') && window.innerWidth>=1024;
                if(onPos){
                    const sidebar=document.querySelector('.app-sidebar');
                    const offset=sidebar?sidebar.getBoundingClientRect().right:0;
                    this.left=offset+(window.innerWidth-offset)/2-33;
                } else { this.left=window.innerWidth-90; }
                this.top=window.innerHeight-90;
            }
            this.clampPosition();
        },
        clampPosition(){
            const size=66, margin=8,v=this.viewport();
            this.left=Math.max(v.left+margin,Math.min(Number(this.left)||margin,v.left+v.width-size-margin));
            this.top=Math.max(v.top+margin,Math.min(Number(this.top)||margin,v.top+v.height-size-margin));
        },
        applyPosition(){
            this.rootStyle={left:this.left+'px',top:this.top+'px',right:'auto',bottom:'auto'};
            this.positionBubble();
        },
        startDrag(e){
            if(e.button!==undefined && e.button!==0)return;
            this.dragging=true; this.moved=false; this.suppressClick=false;
            this.dragStartX=e.clientX; this.dragStartY=e.clientY; this.startLeft=this.left; this.startTop=this.top;
            try{e.currentTarget.setPointerCapture(e.pointerId)}catch(err){}
        },
        dragMove(e){
            if(!this.dragging)return;
            const dx=e.clientX-this.dragStartX, dy=e.clientY-this.dragStartY;
            if(Math.abs(dx)>5 || Math.abs(dy)>5){ this.moved=true; this.suppressClick=true; }
            if(!this.moved)return;
            this.left=this.startLeft+dx; this.top=this.startTop+dy; this.clampPosition(); this.applyPosition();
            if(this.open)this.positionPanel();
        },
        endDrag(){
            if(!this.dragging)return;
            this.dragging=false;
            if(this.moved){
                try{localStorage.setItem('jimnySmartAssistantPosition',JSON.stringify({left:this.left,top:this.top}));}catch(e){}
                setTimeout(()=>this.suppressClick=false,80);
            }
        },
        toggleFromClick(){
            if(this.suppressClick)return;
            if(this.open)this.closePanel();
            else this.openPanel();
        },
        openPanel(){
            if(this.open)return;
            this.open=true;
            this.activeTab='chat';
            this.proactiveVisible=false;
            this.savedBodyOverflow=document.body.style.overflow;
            document.body.style.overflow='hidden';
            if(this.canAnalytics){this.activeTab='analytics';window.JimnyOwnerV20?.load();}
            this.$nextTick(()=>{
                this.runVisualMotion();
                this.positionPanel();
                this.$refs.chatInput?.focus({preventScroll:true});
            });
        },
        closePanel(){
            if(!this.open)return;
            this.open=false;
            this.cancelMotion();
            document.body.style.overflow=this.savedBodyOverflow ?? '';
            this.savedBodyOverflow=null;
            this.$nextTick(()=>this.$refs.root?.querySelector('.smart-fab')?.focus({preventScroll:true}));
        },
        setActiveTab(tab){
            if(!this.canAnalytics && tab==='analytics')return;
            this.activeTab=tab==='analytics'?'analytics':'chat';
            if(this.activeTab==='analytics'){window.JimnyOwnerV20?.load();}
            this.$nextTick(()=>this.positionPanel());
        },
        trapFocus(event){
            if(!this.open || event.key!=='Tab')return;
            const items=Array.from(this.$refs.panel.querySelectorAll('button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href]'))
                .filter(el=>el.getClientRects().length && window.getComputedStyle(el).visibility!=='hidden');
            if(!items.length)return;
            const first=items[0],last=items[items.length-1];
            if(event.shiftKey && document.activeElement===first){event.preventDefault();last.focus();}
            else if(!event.shiftKey && document.activeElement===last){event.preventDefault();first.focus();}
        },
        positionPanel(){
            if(!this.open)return;
            const v=this.viewport();
            const mobile=v.width<=760;
            const width=mobile?v.width:(this.canAnalytics ? Math.min(1440,Math.max(1,v.width-36)) : Math.min(540,Math.max(1,v.width-36)));
            const height=mobile?v.height:Math.min(840,Math.max(1,v.height-36));
            this.panelStyle={
                left:(v.left+(v.width-width)/2)+'px',
                top:(v.top+(v.height-height)/2)+'px',
                right:'auto', bottom:'auto',
                width:width+'px', height:height+'px',
                boxSizing:'border-box'
            };
        },
        async loadMlDecisions(force=false){
            if(!this.canAnalytics || this.mlLoading)return;
            if(!force && this.mlStatus !== 'idle')return;
            this.mlLoading=true;
            this.mlMessage='';
            try{
                const response=await fetch(this.routes.decisions,{
                    headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest','Cache-Control':'no-cache'},
                    cache:'no-store'
                });
                if(response.status===409){
                    this.mlDecision=null;
                    this.mlStatus='blocked';
                    this.mlMessage='Belum ada hasil pipeline Fase 4 yang dipublikasikan, atau verifikasi artefak gagal. Jalankan pipeline Python secara terpisah; tidak ada prediksi yang direkayasa.';
                    return;
                }
                if(response.status===403){throw new Error('Akun ini tidak memiliki akses ke paket keputusan ML.');}
                if(!response.ok){throw new Error('Gagal mengambil paket ML (HTTP '+response.status+').');}
                const data=await response.json();
                if(!data || data.phase!==5 || !['READY_FOR_REVIEW','REVIEW_REQUIRED'].includes(data.status) ||
                    data.integrity?.verified !== true || data.safety?.read_only !== true ||
                    data.safety?.auto_restock !== false || data.safety?.stock_mutated !== false ||
                    !Array.isArray(data.restock?.recommendations)){
                    throw new Error('Struktur atau deklarasi keamanan paket ML tidak sesuai.');
                }
                this.mlDecision=data;
                this.mlStatus='verified';
                this.mlShowAll=false;
                this.mlDetailsOpen=false;
            }catch(error){
                this.mlDecision=null;
                this.mlStatus='error';
                this.mlMessage=error.message||'Tidak dapat menghubungi layanan ML.';
            }finally{this.mlLoading=false;}
        },
        mlForecast(){return this.mlDecision?.forecast?.forecast || null;},
        mlRows(){return Array.isArray(this.mlDecision?.restock?.recommendations) ? this.mlDecision.restock.recommendations : [];},
        mlDetailRows(){
            const rows=this.mlRows().filter(row=>row && row.status!=='inactive_or_deleted');
            return rows.slice().sort((a,b)=>{
                const priority=x=>{
                    const q=Number(x.restock_qty);
                    return x.status==='restock' && Number.isFinite(q) && q>0 ? q : 0;
                };
                const delta=priority(b)-priority(a);
                if(delta!==0)return delta;
                const demand=x=>{const n=Number(x.point);return Number.isFinite(n) && n>=0 ? n : -1;};
                return demand(b)-demand(a);
            });
        },
        mlQty(value,suffix=''){
            if(value===null || value===undefined || value==='')return '—';
            const n=Number(value);
            return Number.isFinite(n) && n>=0 ? n.toLocaleString('id-ID',{maximumFractionDigits:1})+suffix : '—';
        },
        mlRecommendedCount(){return this.mlRows().filter(x=>x.status==='restock' && Number(x.restock_qty)>0).length;},
        mlOperational(){
            const d=this.mlDecision;if(!d)return false;
            let today='';
            try{today=new Intl.DateTimeFormat('sv-SE',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());}catch(e){return false;}
            return d.restock?.mode==='operational_input' && d.restock?.snapshot_source==='actual' &&
                d.restock?.date===today && d.forecast?.historical_replay===false && d.status==='READY_FOR_REVIEW';
        },
        mlRowStatus(status){
            return ({restock:'Perlu dipertimbangkan',sufficient:'Stok mencukupi',insufficient_calibration:'Kalibrasi belum cukup',
                inactive_or_deleted:'Menu nonaktif',missing_snapshot:'Snapshot stok tidak ada',missing_forecast:'Forecast tidak ada'})[status] || (status || 'Periksa manual');
        },
        mlChatResponse(){
            if(this.mlStatus!=='verified' || !this.mlDecision){
                return 'Paket ML belum tersedia. '+(this.mlStatus==='error' ? this.mlMessage : 'Jalankan pipeline JSA, lalu sinkronkan.');
            }
            const f=this.mlForecast(),n=this.mlRecommendedCount();
            const status=this.mlOperational() ? 'Siap ditinjau; tetap perlu persetujuan.' : 'DEMO / perlu review — bukan untuk pembelian stok.';
            return 'Hasil ML JSA ✓\nModel: '+(f?.model||'—')+'\nPrediksi: '+this.mlQty(f?.total?.point,' porsi')+'\nPrioritas restock: '+n+' menu\n'+status;
        },
        async askMl(text='Hasil ML JSA'){
            if(this.loading)return;
            this.messages.push({role:'user',text});this.loading=true;this.input='';this.scroll();
            try{
                await this.loadMlDecisions(true);
                this.messages.push({role:'bot',text:this.mlChatResponse()});
            }finally{this.loading=false;this.scroll();}
        },
        async loadAnalytics(force=false){
            if(!this.canAnalytics || this.analyticsLoading)return;
            if(!force && this.analytics)return;

            this.trendHover=null;
            this.analyticsLoading=true;
            this.analyticsError='';

            try{
                const params=new URLSearchParams({
                    days:String(this.analyticsDays)
                });
                if(this.analyticsMenu!==''){
                    params.set('menu_id',this.analyticsMenu);
                }
                const response=await fetch(
                    '/smart-assistant/analytics?'+params.toString(),{
                    headers:{
                        'Accept':'application/json',
                        'X-Requested-With':'XMLHttpRequest'
                    }
                });

                if(!response.ok){
                    if(response.status===404){
                        throw new Error(
                            'Data analitik belum tersedia. Silakan coba Perbarui setelah layanan terhubung.'
                        );
                    }
                    if(response.status===403){
                        throw new Error('Akses analitik tidak diizinkan.');
                    }
                    throw new Error('Gagal membaca analitik (HTTP '+response.status+').');
                }

                const data=await response.json();

                if(!data || !Array.isArray(data.sales_trend)){
                    throw new Error('Format respons API analitik belum sesuai.');
                }

                this.analyticsMenus=Array.isArray(data.menu_options)
                    ? data.menu_options
                    : [];
                this.analytics=data;
                if(this.open)this.$nextTick(()=>this.runVisualMotion());
            }catch(error){
                this.analyticsError=error.message ||
                    'Tidak dapat membaca data analitik.';
            }finally{
                this.analyticsLoading=false;
            }
        },
        onTrendPointer(event){
            const series=this.analytics?.sales_trend;
            if(!Array.isArray(series) || series.length < 2)return;
            const rect=event.currentTarget.getBoundingClientRect();
            if(!rect.width)return;
            const x=(event.clientX-rect.left)*520/rect.width;
            const index=Math.max(0,Math.min(series.length-1,Math.round((x-24)*(series.length-1)/476)));
            this.trendHover=this.trendMarkers(series,'qty')[index] || null;
        },
        stepTrendHover(direction){
            const series=this.analytics?.sales_trend;
            if(!Array.isArray(series) || series.length < 2)return;
            const points=this.trendMarkers(series,'qty');
            const prev=this.trendHover?.index;
            const index=prev===undefined ? points.length-1 : Math.max(0,Math.min(points.length-1,prev+direction));
            this.trendHover=points[index] || null;
        },
        totalGraphQty(series){
            if(!Array.isArray(series))return 0;

            return series.reduce((sum,item)=>
                sum+Math.max(0,Number(item.qty)||0),0
            );
        },
        periodScope(){
            if(!this.analytics)return '';

            const days=Number(this.analytics.period_days)||
                Number(this.analyticsDays)||30;

            const id=this.analytics.selected_menu_id;

            let menu='Semua menu';

            if(id!==null && id!==undefined){
                const found=this.analyticsMenus.find(
                    item=>String(item.id)===String(id)
                );

                menu=found?.name||'Menu terpilih';
            }

            return 'Total '+days+' hari - '+menu;
        },
        visiblePeakHours(){
            const hours=this.analytics?.peak_hours||[];

            if(this.showAllHours)return hours;

            return hours.filter(item=>
                Number(item.transactions)>0
            );
        },        trendMarkers(series,key){
            if(!Array.isArray(series) || !series.length)return [];

            const values=series.map(item =>
                Math.max(0,Number(item[key])||0)
            );
            const maximum=Math.max(1,...values);

            return series.map((item,index)=>{
                const x=series.length===1
                    ? 260
                    : 24+(index*476/(series.length-1));

                const y=165-(values[index]/maximum)*130;

                return {
                    index,
                    x:x.toFixed(2),
                    y:y.toFixed(2),
                    qty:values[index],
                    date:String(item.date||'')
                };
            });
        },
        trendPeak(series){
            if(!Array.isArray(series) || !series.length)return 0;
            return Math.max(
                0,
                ...series.map(item=>Math.max(0,Number(item.qty)||0))
            );
        },
        shortDate(value){
            if(!value)return '—';
            const parts=String(value).split('-');
            if(parts.length!==3)return String(value);
            return parts[2]+'/'+parts[1];
        },
        peakHourShort(){
            const hours=(this.analytics?.peak_hours || []).filter(row=>Number(row.transactions)>0);
            if(!hours.length)return '—';
            const top=hours.reduce((best,row)=>Number(row.transactions)>Number(best.transactions)?row:best);
            return String(top.hour).padStart(2,'0')+':00';
        },
        peakSummary(){
            const hours=this.analytics?.peak_hours||[];
            const valid=hours.filter(item=>
                Number(item.transactions)>0
            );

            if(!valid.length)return 'Belum ada transaksi pada periode ini';

            const peak=valid.reduce((best,item)=>
                Number(item.transactions)>Number(best.transactions)
                    ? item : best
            );

            return 'Transaksi terbanyak tercatat pukul '+
                String(peak.hour).padStart(2,'0')+
                ':00 ('+peak.transactions+' transaksi)';
        },        chartPoints(series,key){
            if(!Array.isArray(series) || !series.length)return '';

            const values=series.map(item=>
                Math.max(0,Number(item[key])||0)
            );
            const maximum=Math.max(1,...values);

            return values.map((value,index)=>{
                const x=series.length===1
                    ? 260
                    : 24+(index*476/(series.length-1));
                const y=165-(value/maximum)*130;
                return x.toFixed(1)+','+y.toFixed(1);
            }).join(' ');
        },
        stockBarWidth(item){
            const stock=Math.max(0,Number(item.stock)||0);
            const reference=Math.max(
                1,
                Number(item.minimum_stock)||1
            );
            return Math.min(100,(stock/reference)*100);
        },
        hourBarHeight(item){
            const hours=this.analytics?.peak_hours||[];
            const maximum=Math.max(
                1,
                ...hours.map(hour=>Number(hour.transactions)||0)
            );
            return Math.max(
                0,
                Math.min(100,(Number(item.transactions)||0)/maximum*100)
            );
        },        async ask(text){
            text=(text||'').trim(); if(!text||this.loading)return;
            if(!this.canAnalytics && /(hasil ml|model ml|rekomendasi ml|restok ml|restock ml|forecast ml|fase [2-5]|hasil pipeline|prediksi per menu ml)/i.test(text)){
                return this.askMl(text);
            }
            const history=this.messages.slice(-6).map(m=>({role:m.role==='user'?'user':'assistant',content:String(m.text||'').slice(0,400)}));
            this.messages.push({role:'user',text});this.input='';this.loading=true;this.streamingReply=false;this.scroll();
            const controller=new AbortController();
            const timeout=setTimeout(()=>controller.abort(),58000);
            let replyIndex=-1;
const aiStates={
    idle:{header:'Menunggu AI',message:'JIMNY AI'},
    local:{header:'Qwen3 Aktif',message:'AI Lokal \u00B7 Qwen3 (belum terverifikasi)'},
    calculated:{header:'Kalkulator JSA',message:'Perhitungan input hipotetis'},
    comparison:{header:'Kalkulator POS',message:'Perhitungan data POS'},
    verified:{header:'POS Langsung',message:'Data POS Terverifikasi'},
    fallback:{header:'Mode Cadangan',message:'Mode Cadangan \u00B7 Laravel'},
    error:{header:'AI Terputus',message:'AI \u00B7 Koneksi Terputus'},
    unknown:{header:'AI Tidak Dikenal',message:'Sumber AI Tidak Diketahui'}
};
const setAiStatus=(status)=>{
    const state=aiStates[status]||aiStates.unknown;
    this.aiStatus=Object.prototype.hasOwnProperty.call(aiStates,status)?status:'unknown';
    this.aiStatusText=state.header;
    if(replyIndex>=0)this.messages[replyIndex].label=state.message;
};
setAiStatus('idle');
            const append=(piece)=>{
                if(replyIndex<0){
                    this.messages.push({role:'bot',text:'',label:(aiStates[this.aiStatus]||aiStates.unknown).message});
                    replyIndex=this.messages.length-1;
                    this.streamingReply=true;
                }
                if(typeof piece!=='string' || this.messages[replyIndex].text.length+piece.length>256*1024)throw new Error('AI answer too large');
                this.messages[replyIndex].text+=piece;
                this.messages[replyIndex].label=(aiStates[this.aiStatus]||aiStates.unknown).message;
                this.scroll();
            };
            try{
                const response=await fetch(this.routes.chat,{
                    method:'POST',
                    headers:{'Content-Type':'application/json','Accept':'application/x-ndjson','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
                    body:JSON.stringify({message:text,history,owner_days:window.JimnyOwnerV20?.days||30,owner_horizon:window.JimnyOwnerV20?.horizon||7}),
                    signal:controller.signal
                });
                if(response.status===429){
                    const retry=Number(response.headers.get('Retry-After'));
                    setAiStatus('error');
                    append('Batas permintaan tercapai atau AI sedang sibuk. '+(Number.isFinite(retry)&&retry>0?'Coba lagi setelah '+Math.ceil(retry)+' detik.':'Coba lagi beberapa saat.'));
                    return;
                }
                if(response.status===503){setAiStatus('error');append('Layanan AI belum tersedia. Coba lagi nanti.');return;}
                if(!response.ok){throw new Error('Status '+response.status);}
                const contentType=(response.headers.get('content-type')||'').split(';')[0].trim().toLowerCase();
                const isStream=contentType==='application/x-ndjson' || contentType==='application/ndjson';
                if(!isStream && contentType!=='application/json')throw new Error('Invalid AI content type');
                // Bound browser memory independently of the server-side inference budget.
                const maxBytes=2*1024*1024;
                const maxText=256*1024;
                let totalBytes=0, buffered='', terminal=false, receivedDelta=false;
                const onLine=(line)=>{
                    if(!line.trim())return;
                    if(terminal)throw new Error('Unexpected event after terminal');
                    const event=JSON.parse(line);
                    if(!event || typeof event!=='object' || Array.isArray(event) || typeof event.text!=='string')throw new Error('Invalid AI event');
                    if(event.type==='delta'){
                        if(event.text){receivedDelta=true;setAiStatus('local');append(event.text);}
                    }else if(event.type==='done'){
                        if(!receivedDelta || replyIndex<0 || !this.messages[replyIndex].text.trim() || event.text!=='')throw new Error('Empty AI stream');
                        terminal=true;
                    }else if(event.type==='fallback'){
                        if(receivedDelta || !event.text.trim())throw new Error('Invalid fallback');
                        setAiStatus('fallback');append(event.text);terminal=true;
                    }else if(event.type==='error'){
                        setAiStatus('error');append((receivedDelta?'\n\n[Jawaban belum selesai]\n':'')+(event.text.trim()||'Respons terputus.'));terminal=true;
                    }else{
                        throw new Error('Unknown AI event');
                    }
                };
                const consume=(chunk)=>{
                    buffered+=chunk;
                    if(!isStream)return;
                    let index;
                    while((index=buffered.indexOf('\n'))>=0){
                        const line=buffered.slice(0,index);buffered=buffered.slice(index+1);
                        onLine(line);
                    }
                };
                if(response.body && response.body.getReader){
                    const reader=response.body.getReader();
                    const decoder=new TextDecoder('utf-8',{fatal:true});
                    try{
                        while(true){
                            const {done,value}=await reader.read();
                            if(done)break;
                            totalBytes+=value.byteLength;
                            if(totalBytes>maxBytes)throw new Error('AI response too large');
                            consume(decoder.decode(value,{stream:true}));
                        }
                        consume(decoder.decode());
                    }catch(error){
                        controller.abort();
                        throw error;
                    }finally{
                        reader.releaseLock();
                    }
                }else{
                    const raw=await response.text();
                    if(new TextEncoder().encode(raw).byteLength>maxBytes)throw new Error('AI response too large');
                    consume(raw);
                }
                if(isStream){
                    if(buffered.trim())onLine(buffered);
                    if(!terminal)throw new Error('Incomplete AI stream');
                }else{
                    const data=JSON.parse(buffered);
                    if(!data || typeof data!=='object' || Array.isArray(data) || typeof data.answer!=='string' || !data.answer.trim() || data.answer.length>maxText)throw new Error('Invalid AI answer');
                    if(data.fallback===true) setAiStatus("fallback");
                    else if(typeof data.engine==="string" && /^ollama:/i.test(data.engine)) setAiStatus("local");
                    else if(data.answer_verified===true && data.source==="pos_database" && (
                        data.engine==="pos_query:cashier_today" ||
                        (data.data_source_verified===true && ["pos_query:owner_today","pos_query:menu_stock","pos_query:top_menu_7d"].includes(data.engine))
                    )) setAiStatus("verified");
                    else if(data.calculation_verified===true && data.engine==="calculator:explicit_change" && data.source==="user_hypothetical") setAiStatus("calculated");
                    else if(data.answer_verified===true && data.engine==="calculator:pos_period_change" && data.source==="pos_database") setAiStatus("comparison");
                    else setAiStatus("unknown");
                    append(data.answer);
                    this.messages[replyIndex].engine=typeof data.engine==="string"?data.engine:null;
                    this.messages[replyIndex].source=typeof data.source==="string"?data.source:null;
                    this.messages[replyIndex].fallback=data.fallback===true;
                }
                if(replyIndex<0||!this.messages[replyIndex].text.trim()){setAiStatus('error');append('AI belum menghasilkan jawaban. Coba lagi.');}
            }catch(e){
                setAiStatus('error');
                const partial=replyIndex>=0;
                if(partial){
                    this.messages[replyIndex].text=this.messages[replyIndex].text.slice(0,256*1024-512);
                    delete this.messages[replyIndex].engine;
                    delete this.messages[replyIndex].source;
                    delete this.messages[replyIndex].fallback;
                }
                append((partial?'\n\n[Jawaban belum selesai atau tidak valid]\n':'')+(e.name==='AbortError'?'AI membutuhkan waktu terlalu lama. Coba pertanyaan lebih singkat.':'Respons AI gagal atau tidak lengkap. Coba lagi.'));
            }finally{
                clearTimeout(timeout);this.loading=false;this.streamingReply=false;this.scroll();
            }
        },
        scroll(){this.$nextTick(()=>{if(this.$refs.messages)this.$refs.messages.scrollTop=this.$refs.messages.scrollHeight;});}
    }
}

export function registerSmartAssistantComponents(Alpine){
    Alpine.data('jimnySmartAssistant',createSmartAssistant);
    Alpine.data('jimnySmartInsight',()=>({
        get insightShown(){return this.showAllInsights || this.index<2;},
    }));
    Alpine.data('jimnySmartMessage',()=>({
        get messageRowClass(){return this.message.role==='user'?'is-user':'is-bot';},
        get messageBubbleClass(){return this.message.role==='user'?'smart-user':'smart-bot';},
    }));
}
