{{--
    Partial: Filter Bar (Project + Datepicker) & Date Picker Modal
    Variables: $projects, $projectId, $startDate, $endDate
--}}

{{-- ══ CSS ══ --}}
<style>
/* ══ Filter-Datepicker Variables (fallbacks) ═════════ */
:root {
    --do-primary        : var(--bs-primary, #4361EE);
    --do-primary-rgb    : var(--bs-primary-rgb, 67,97,238);
    --do-primary-lt     : rgba(var(--do-primary-rgb,67,97,238),.10);
    --do-slate-50       : #F8FAFC;
    --do-slate-100      : #F1F5F9;
    --do-slate-200      : #E2E8F0;
    --do-slate-300      : #CBD5E1;
    --do-slate-400      : #94A3B8;
    --do-slate-500      : #64748B;
    --do-slate-600      : #475569;
    --do-slate-700      : #334155;
    --do-slate-800      : #1E293B;
    --do-slate-900      : #0F172A;
    --do-radius         : 12px;
    --do-radius-sm      : 8px;
    --do-shadow-sm      : 0 1px 3px rgba(15, 23, 42, 0),0 1px 2px rgba(15,23,42,.04);
    --do-shadow-md      : 0 4px 14px rgba(15, 23, 42, 0);
    --do-shadow-lg      : 0 10px 30px rgba(15, 23, 42, 0);
}

/* ══ Animations (safe re-declare) ════════════════════ */
@keyframes fadeUp    { from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:translateY(0)} }
@keyframes overlayIn { from{opacity:0} to{opacity:1} }

/* ══ Filter Bar ══════════════════════════════════════ */
.do-filter-card {
    background:#fff; border-radius:var(--do-radius);
    border:1px solid var(--do-slate-200); box-shadow:var(--do-shadow-sm);
    padding:14px 18px; margin-bottom:20px;
}
.do-filter-row { display:flex; align-items:flex-end; gap:12px; flex-wrap:wrap; }
.do-filter-group { display:flex; flex-direction:column; gap:5px; min-width:0; }
.do-filter-label {
    font-size:10px; font-weight:700; color:var(--do-slate-500);
    text-transform:uppercase; letter-spacing:.5px;
}
.do-filter-select {
    padding:7px 12px; border:1px solid var(--do-slate-200);
    border-radius:var(--do-radius-sm);
    font-size:13px; font-weight:500; color:var(--do-slate-800);
    background:var(--do-slate-50); outline:none;
    transition:border-color .14s, box-shadow .14s;
    min-width:220px; cursor:pointer;
    height:36px; box-sizing:border-box;
    -webkit-appearance:none; appearance:none;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
    background-repeat:no-repeat; background-position:right 10px center;
    padding-right:30px;
}
.do-filter-select:focus {
    border-color:var(--do-primary);
    box-shadow:0 0 0 3px var(--do-primary-lt);
    background:#fff;
}
.do-date-trigger {
    display:flex; align-items:center; gap:8px; padding:7px 14px;
    background:var(--do-slate-50); border:1px solid var(--do-slate-200);
    border-radius:var(--do-radius-sm); font-size:13px; font-weight:500;
    color:var(--do-slate-800); cursor:pointer; min-width:220px;
    transition:border-color .14s, box-shadow .14s;
    height:36px; box-sizing:border-box;
}
.do-date-trigger:hover {
    border-color:var(--do-primary);
    box-shadow:0 0 0 3px var(--do-primary-lt);
    background:#fff;
}
.do-date-trigger i { font-size:14px; color:var(--do-slate-400); }
.do-date-trigger span { flex:1; }
.do-filter-submit {
    display:inline-flex; align-items:center; gap:6px; padding:7px 18px;
    background:var(--do-primary); color:#fff; border:none;
    border-radius:var(--do-radius-sm); font-size:13px; font-weight:700;
    cursor:pointer; transition:filter .14s, box-shadow .14s;
    white-space:nowrap; margin-left:auto;
}
.do-filter-submit:hover { filter:brightness(1.1); box-shadow:0 4px 12px var(--do-primary-lt); }
.do-filter-submit i { font-size:14px; }

/* ══ Date Picker Modal ═══════════════════════════════ */
.do-dp-modal {
    position:fixed; inset:0; z-index:10000;
    display:none; align-items:center; justify-content:center;
    background:rgba(15,23,42,.55); backdrop-filter:blur(6px);
}
.do-dp-modal.show { display:flex; animation:overlayIn .2s ease-out; }
.do-dp-overlay { position:absolute; inset:0; cursor:pointer; }
.do-dp-container {
    position:relative; background:#fff;
    border-radius:var(--do-radius); box-shadow:var(--do-shadow-lg);
    display:flex; max-width:860px; width:90%; max-height:90vh;
    z-index:10001; animation:fadeUp .25s ease-out;
}
.do-dp-sidebar {
    width:170px; background:var(--do-slate-50);
    border-right:1px solid var(--do-slate-200);
    padding:14px 10px; border-radius:var(--do-radius) 0 0 var(--do-radius);
    display:flex; flex-direction:column; gap:2px; flex-shrink:0;
}
.do-dp-preset {
    padding:8px 14px; background:transparent; border:none;
    border-radius:var(--do-radius-sm); font-size:12px; font-weight:600;
    color:var(--do-slate-700); text-align:left; cursor:pointer; transition:all .13s;
}
.do-dp-preset:hover { background:#fff; color:var(--do-primary); }
.do-dp-preset.active { background:var(--do-primary); color:#fff; }
.do-dp-content { flex:1; padding:20px; display:flex; flex-direction:column; overflow:hidden; }
.do-dp-header { display:flex; align-items:flex-start; gap:16px; margin-bottom:16px; }
.do-dp-nav {
    width:32px; height:32px; border-radius:var(--do-radius-sm);
    background:var(--do-slate-50); border:1px solid var(--do-slate-200);
    display:flex; align-items:center; justify-content:center; cursor:pointer;
    transition:all .13s; flex-shrink:0; font-size:15px; color:var(--do-slate-600);
}
.do-dp-nav:hover { background:var(--do-primary); border-color:var(--do-primary); color:#fff; }
.do-dp-cals { display:flex; gap:20px; flex:1; }
.do-cal { flex:1; }
.do-cal-month { font-size:13px; font-weight:700; color:var(--do-slate-900); text-align:center; margin-bottom:12px; }
.do-cal-wdays { display:grid; grid-template-columns:repeat(7,1fr); gap:3px; margin-bottom:6px; }
.do-cal-wd { text-align:center; font-size:10px; font-weight:700; color:var(--do-slate-400); padding:6px 0; }
.do-cal-days { display:grid; grid-template-columns:repeat(7,1fr); gap:3px; }
.do-cal-day {
    aspect-ratio:1; display:flex; align-items:center; justify-content:center;
    font-size:12px; font-weight:500; border-radius:var(--do-radius-sm);
    cursor:pointer; background:transparent; border:none; padding:0;
    font-family:inherit; color:var(--do-slate-800); transition:all .12s;
}
.do-cal-day:hover:not(.dim):not(:disabled) { background:var(--do-slate-100); }
.do-cal-day.dim       { color:var(--do-slate-300); cursor:default; }
.do-cal-day:disabled  { color:var(--do-slate-300); cursor:not-allowed; }
.do-cal-day.today     { border:1.5px solid var(--do-primary); }
.do-cal-day.selected  { background:var(--do-primary); color:#fff; }
.do-cal-day.in-range  { background:var(--do-primary-lt); color:var(--do-primary); }
.do-dp-display {
    padding:10px 16px; background:var(--do-slate-50);
    border:1px solid var(--do-slate-200); border-radius:var(--do-radius-sm);
    text-align:center; margin-bottom:16px;
}
.do-dp-display span { font-size:13px; font-weight:600; color:var(--do-slate-800); }
.do-dp-footer { display:flex; gap:8px; justify-content:flex-end; }
.do-dp-cancel {
    padding:7px 16px; border-radius:var(--do-radius-sm); font-size:12px; font-weight:600;
    cursor:pointer; transition:background .12s; border:1px solid var(--do-slate-200);
    background:var(--do-slate-50); color:var(--do-slate-700);
}
.do-dp-cancel:hover { background:var(--do-slate-100); }
.do-dp-apply {
    padding:7px 18px; border-radius:var(--do-radius-sm); font-size:12px; font-weight:700;
    cursor:pointer; transition:filter .12s; border:none;
    background:var(--do-primary); color:#fff;
}
.do-dp-apply:hover { filter:brightness(1.1); }

/* ══ Responsive ══ */
@media(max-width:768px) {
    .do-filter-row { flex-direction:column; align-items:stretch; }
    .do-filter-submit { margin-left:0; justify-content:center; }
    .do-date-trigger { min-width:auto; }

    /* Modal Responsive Mobile View */
    .do-dp-modal {
        padding: 12px;
        align-items: center;
        justify-content: center;
    }
    .do-dp-container {
        flex-direction: column;
        width: 100%;
        max-width: min(360px, calc(100vw - 20px));
        max-height: 92vh;
        overflow-y: auto;
        box-sizing: border-box;
    }
    .do-dp-sidebar {
        width: 100%;
        border-right: none;
        border-bottom: 1px solid var(--do-slate-200);
        padding: 8px 10px;
        border-radius: var(--do-radius) var(--do-radius) 0 0;
        flex-direction: row;
        overflow-x: auto;
        white-space: nowrap;
        gap: 6px;
        -webkit-overflow-scrolling: touch;
    }
    .do-dp-sidebar::-webkit-scrollbar {
        height: 3px;
    }
    .do-dp-sidebar::-webkit-scrollbar-thumb {
        background: var(--do-slate-300);
        border-radius: 3px;
    }
    .do-dp-preset {
        padding: 6px 12px;
        font-size: 11px;
        flex-shrink: 0;
        border-radius: var(--do-radius-sm);
        background: var(--do-slate-100);
    }
    .do-dp-content {
        padding: 12px 10px;
        flex: none;
        overflow: visible;
    }
    .do-dp-header {
        align-items: center;
        gap: 6px;
        margin-bottom: 10px;
    }
    .do-dp-nav {
        width: 30px;
        height: 30px;
        font-size: 14px;
        flex-shrink: 0;
    }
    .do-dp-cals {
        gap: 0;
        min-width: 0;
    }
    #doCal2 {
        display: none !important;
    }
    .do-cal-month {
        font-size: 13px;
        margin-bottom: 8px;
    }
    .do-cal-wdays {
        gap: 2px;
        margin-bottom: 4px;
    }
    .do-cal-wd {
        font-size: 9.5px;
        padding: 4px 0;
    }
    .do-cal-days {
        gap: 2px;
    }
    .do-cal-day {
        font-size: 12px;
        min-height: 30px;
    }
    .do-dp-display {
        padding: 8px;
        margin-bottom: 10px;
    }
    .do-dp-display span {
        font-size: 11.5px;
        word-break: break-all;
    }
    .do-dp-footer {
        display: flex;
        gap: 8px;
    }
    .do-dp-cancel, .do-dp-apply {
        flex: 1;
        text-align: center;
        padding: 8px 0;
        font-size: 12px;
    }
}
</style>

{{-- ══ Filter Card HTML ══ --}}
<div class="do-filter-card fade-up fade-up-d1">
    <form id="doFilterForm" method="GET">
        <input type="hidden" name="project_id" id="hiddenProjectId" value="{{ $projectId }}">
        <input type="hidden" name="start_date"  id="hiddenStartDate" value="{{ $startDate }}">
        <input type="hidden" name="end_date"     id="hiddenEndDate"   value="{{ $endDate }}">
        <div class="do-filter-row">
            <div class="do-filter-group">
                <label class="do-filter-label">Project</label>
                <select class="do-filter-select" id="doProject">
                    @foreach($projects as $p)
                    <option value="{{ $p['id'] }}" {{ $p['id'] == $projectId ? 'selected' : '' }}>
                        {{ $p['name'] ?? $p['title'] ?? 'Project #'.$p['id'] }}
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="do-filter-group">
                <label class="do-filter-label">Tanggal</label>
                <button type="button" class="do-date-trigger" id="doDateTrigger">
                    <i class="ph ph-calendar-blank"></i>
                    <span id="doDateDisplay">{{ $startDate }} – {{ $endDate }}</span>
                    <i class="ph ph-caret-down"></i>
                </button>
            </div>
        </div>
    </form>
</div>

{{-- ══ Date Picker Modal ══ --}}
<div class="do-dp-modal" id="doDpModal">
    <div class="do-dp-overlay" onclick="DPicker.close()"></div>
    <div class="do-dp-container">
        <div class="do-dp-sidebar">
            <button type="button" class="do-dp-preset" data-p="today">Today</button>
            <button type="button" class="do-dp-preset" data-p="yesterday">Yesterday</button>
            <button type="button" class="do-dp-preset" data-p="last7">Last 7 Days</button>
            <button type="button" class="do-dp-preset" data-p="last30">Last 30 Days</button>
            <button type="button" class="do-dp-preset active" data-p="thismonth">This Month</button>
            <button type="button" class="do-dp-preset" data-p="lastmonth">Last Month</button>
            <button type="button" class="do-dp-preset" data-p="custom">Custom Range</button>
        </div>
        <div class="do-dp-content">
            <div class="do-dp-header">
                <button type="button" class="do-dp-nav" onclick="DPicker.nav(-1)"><i class="ph ph-caret-left"></i></button>
                <div class="do-dp-cals">
                    <div class="do-cal" id="doCal1"></div>
                    <div class="do-cal" id="doCal2"></div>
                </div>
                <button type="button" class="do-dp-nav" onclick="DPicker.nav(1)"><i class="ph ph-caret-right"></i></button>
            </div>
            <div class="do-dp-display">
                <span id="doDpRangeText">{{ $startDate }} – {{ $endDate }}</span>
            </div>
            <div id="doDpWarn" style="display:none;background:#FEF2F2;border:1px solid #FECACA;color:#B91C1C;border-radius:6px;padding:8px 12px;font-size:12px;font-weight:600;margin-bottom:10px;"></div>
            <div class="do-dp-footer">
                <button type="button" class="do-dp-cancel" onclick="DPicker.close()">Cancel</button>
                <button type="button" class="do-dp-apply" id="doDpApply" onclick="DPicker.apply()">Apply</button>
            </div>
        </div>
    </div>
</div>

{{-- ══ JavaScript ══ --}}
<script>
(function(){
const _dpEl = id => document.getElementById(id);
const MAX_RANGE_DAYS = 93;
const DPicker = (()=>{
    let ds=null,de=null,m1=new Date(),m2=new Date(),pickStart=true;
    const MN=['January','February','March','April','May','June','July','August','September','October','November','December'];
    const WD=['Su','Mo','Tu','We','Th','Fr','Sa'];
    function parseLocal(s){
        if(!s)return null;
        const p=String(s).split('-');
        if(p.length===3) return new Date(+p[0],+p[1]-1,+p[2]);
        return new Date(s);
    }
    function rangeDays(a,b){
        if(!a||!b)return 0;
        const u1=Date.UTC(a.getFullYear(),a.getMonth(),a.getDate());
        const u2=Date.UTC(b.getFullYear(),b.getMonth(),b.getDate());
        return Math.round((u2-u1)/86400000)+1;
    }
    function thisMonthRange(){
        const today=new Date(); today.setHours(0,0,0,0);
        return { s: new Date(today.getFullYear(), today.getMonth(), 1), e: new Date(today) };
    }
    function init(){
        const params = new URLSearchParams(window.location.search);
        const urlS = params.get('start_date');
        const urlE = params.get('end_date');
        const urlP = params.get('project_id');

        /* ── Redirect dengan project_id dari storage jika belum ada ── */
        if(!urlP) {
            const gp = localStorage.getItem('selected_project_id');
            if(gp) { params.set('project_id', gp); window.location.search = params.toString(); return; }
        }

        /* ── Default tanggal: pakai URL jika ada, fallback THIS MONTH ── */
        const si=_dpEl('hiddenStartDate'),ei=_dpEl('hiddenEndDate');
        if(urlS && urlE){
            ds=parseLocal(urlS);
            de=parseLocal(urlE);
            if(rangeDays(ds,de)>MAX_RANGE_DAYS || rangeDays(ds,de)<1){
                const tm=thisMonthRange();ds=tm.s;de=tm.e;
            }
            /* Cek apakah range = this month → highlight preset */
            const tm=thisMonthRange();
            if(fmt(ds)===fmt(tm.s) && fmt(de)===fmt(tm.e)){
                setActivePreset('thismonth');
            } else {
                setActivePreset('custom');
            }
        } else {
            /* Tidak ada URL param → default ke bulan ini */
            const tm=thisMonthRange();
            ds=tm.s; de=tm.e;
            setActivePreset('thismonth');
            /* Auto-redirect agar URL sinkron */
            if(urlP || localStorage.getItem('selected_project_id')){
                params.set('start_date', fmt(ds));
                params.set('end_date',   fmt(de));
                if(!urlP && localStorage.getItem('selected_project_id'))
                    params.set('project_id', localStorage.getItem('selected_project_id'));
                window.location.search = params.toString();
                return;
            }
        }

        if(si) si.value = fmt(ds);
        if(ei) ei.value = fmt(de);
        const dd = _dpEl('doDateDisplay');
        if(dd) dd.textContent = fmt(ds) + ' – ' + fmt(de);

        m1=new Date(ds.getFullYear(), ds.getMonth(), 1); m2=new Date(ds.getFullYear(), ds.getMonth()+1, 1);
        render();
        _dpEl('doDateTrigger')?.addEventListener('click',open);
        document.querySelectorAll('.do-dp-preset').forEach(b=>b.addEventListener('click',onPreset));
        document.addEventListener('keydown',e=>{if(e.key==='Escape')close();});
        _dpEl('doProject')?.addEventListener('change',function(){
            _dpEl('hiddenProjectId').value=this.value;
            _dpEl('hiddenStartDate').value = fmt(ds);
            _dpEl('hiddenEndDate').value = fmt(de);
            _dpEl('doFilterForm').submit();
        });
    }
    function setActivePreset(p){
        document.querySelectorAll('.do-dp-preset').forEach(b=>b.classList.toggle('active', b.dataset.p===p));
    }
    function open(){_dpEl('doDpModal').classList.add('show');render();}
    function close(){_dpEl('doDpModal').classList.remove('show');}
    function apply(){
        const days=rangeDays(ds,de);
        if(days<1||days>MAX_RANGE_DAYS){
            updDisp();
            return;
        }
        _dpEl('hiddenStartDate').value=fmt(ds);
        _dpEl('hiddenEndDate').value=fmt(de);
        _dpEl('doDateDisplay').textContent=fmt(ds)+' – '+fmt(de);
        localStorage.setItem('smadiment_g_start', fmt(ds));
        localStorage.setItem('smadiment_g_end', fmt(de));
        close();
        _dpEl('doFilterForm').submit();
    }
    function nav(dir){m1=new Date(m1.getFullYear(),m1.getMonth()+dir,1);m2=new Date(m1.getFullYear(),m1.getMonth()+1,1);render();}
    function onPreset(e){
        const p=e.target.dataset.p;
        setActivePreset(p);
        const today=new Date();today.setHours(0,0,0,0);
        switch(p){
            case 'today':     ds=new Date(today);de=new Date(today);break;
            case 'yesterday': ds=new Date(today);ds.setDate(today.getDate()-1);de=new Date(ds);break;
            case 'last7':     de=new Date(today);ds=new Date(today);ds.setDate(today.getDate()-6);break;
            case 'last30':    de=new Date(today);ds=new Date(today);ds.setDate(today.getDate()-29);break;
            case 'thismonth': {const tm=thisMonthRange();ds=tm.s;de=tm.e;break;}
            case 'lastmonth': ds=new Date(today.getFullYear(),today.getMonth()-1,1);de=new Date(today.getFullYear(),today.getMonth(),0);break;
        }
        if(p!=='custom'){m1=new Date(ds.getFullYear(),ds.getMonth(),1);m2=new Date(ds.getFullYear(),ds.getMonth()+1,1);}
        updDisp();render();
    }
    function render(){renderCal('doCal1',m1);renderCal('doCal2',m2);updDisp();}
    function renderCal(id,month){
        const el=_dpEl(id);if(!el)return;
        const y=month.getFullYear(),mn=month.getMonth();
        const first=new Date(y,mn,1),last=new Date(y,mn+1,0),prevL=new Date(y,mn,0);
        const today=new Date();today.setHours(0,0,0,0);
        let h=`<div class="do-cal-month">${MN[mn]} ${y}</div>
               <div class="do-cal-wdays">${WD.map(d=>`<div class="do-cal-wd">${d}</div>`).join('')}</div>
               <div class="do-cal-days">`;
        for(let i=0;i<first.getDay();i++) h+=`<button type="button" class="do-cal-day dim" disabled>${prevL.getDate()-(first.getDay()-1-i)}</button>`;
        for(let d=1;d<=last.getDate();d++){
            const date=new Date(y,mn,d);date.setHours(0,0,0,0);
            let cls='do-cal-day';
            if(sD(date,today))cls+=' today';
            if(date>today)cls+=' dim';
            if(ds&&de){if(sD(date,ds)||sD(date,de))cls+=' selected';else if(date>ds&&date<de)cls+=' in-range';}
            h+=`<button type="button" class="${cls}" data-date="${fmt(date)}" ${date>today?'disabled':''}>${d}</button>`;
        }
        const rem=last.getDay()===6?0:6-last.getDay();
        for(let i=1;i<=rem;i++) h+=`<button type="button" class="do-cal-day dim" disabled>${i}</button>`;
        h+='</div>';el.innerHTML=h;
        el.querySelectorAll('.do-cal-day:not(.dim):not(:disabled)').forEach(btn=>{
            btn.addEventListener('click',function(){
                const d=parseLocal(this.dataset.date);
                setActivePreset('custom');
                if(pickStart||d<ds){ds=d;de=d;pickStart=false;}
                else{if(d>=ds)de=d;else{de=ds;ds=d;}pickStart=true;}
                updDisp();render();
            });
        });
    }
    function updDisp(){
        const el=_dpEl('doDpRangeText');
        const warnEl=_dpEl('doDpWarn');
        const applyBtn=_dpEl('doDpApply');
        if(!ds||!de)return;
        const days=rangeDays(ds,de);
        const outOfRange=days<1||days>MAX_RANGE_DAYS;
        if(el) el.textContent=`${fmt(ds)} – ${fmt(de)} (${days} hari · maks. 3 bulan / ${MAX_RANGE_DAYS} hari)`;
        if(warnEl){
            if(outOfRange){
                warnEl.textContent=`Out of range: rentang ${days} hari melebihi batas maksimal 1–3 bulan (${MAX_RANGE_DAYS} hari).`;
                warnEl.style.display='block';
            } else {
                warnEl.style.display='none';
            }
        }
        if(applyBtn){
            applyBtn.disabled=outOfRange;
            applyBtn.style.opacity=outOfRange?'0.45':'1';
            applyBtn.style.cursor=outOfRange?'not-allowed':'pointer';
        }
    }
    function fmt(d){if(!d)return '';return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;}
    function sD(a,b){return a&&b&&a.getFullYear()===b.getFullYear()&&a.getMonth()===b.getMonth()&&a.getDate()===b.getDate();}
    return{init,open,close,apply,nav};
})();

window.DPicker = DPicker;

_dpEl('doFilterForm')?.addEventListener('submit',function(e){e.preventDefault();_dpEl('hiddenProjectId').value=_dpEl('doProject').value;this.submit();});

document.addEventListener('DOMContentLoaded',()=>DPicker.init());
})();
</script>

