<style>
.hh-stack{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0}.hh-stack>*{min-width:0}.hh-hero{padding:2rem;border-radius:1.25rem;background:linear-gradient(115deg,#113c43,#176e72);color:white;display:flex;align-items:center;justify-content:space-between;gap:1.5rem;flex-wrap:wrap;min-width:0}.hh-hero>*{min-width:0;max-width:100%}
.hh-hero h2{font-size:1.7rem;font-weight:700;letter-spacing:-.03em}.hh-hero p{color:#c9e5e3;max-width:46rem;margin-top:.5rem}.hh-kicker{font-size:.75rem;letter-spacing:.14em;text-transform:uppercase;color:#9cdbcf;margin-bottom:.65rem}
.hh-picker{display:flex;gap:.75rem;flex-wrap:wrap}.hh-picker label{color:#c9e5e3;font-size:.85rem}.hh-hero .hh-link{color:#c9e5e3}
.hh-month-picker{align-items:flex-end}.hh-month-arrow{display:inline-flex;align-items:center;justify-content:center;min-height:2.8rem;min-width:2.8rem;border:1px solid #85bbb5;border-radius:.65rem;color:#fff;transition:background .15s}.hh-month-arrow .hh-icon{color:inherit}.hh-month-arrow:hover{background:#ffffff1a}
.hh-month-shortcuts{display:flex;gap:.5rem;flex-basis:100%;width:100%;min-width:0;overflow-x:auto;padding:.1rem .1rem .4rem}.hh-month-shortcuts a{flex-shrink:0;padding:.5rem .85rem;border:1px solid #85bbb566;border-radius:99px;color:#dcf4ef;font-size:.85rem;white-space:nowrap;transition:background .15s}.hh-month-shortcuts a:hover{background:#ffffff1a}.hh-month-shortcuts a[aria-current]{background:#dcf4ef;color:#143f46;border-color:#dcf4ef;font-weight:650}.hh-month-shortcuts a:focus-visible,.hh-month-arrow:focus-visible{outline:2px solid #fff;outline-offset:3px}
.hh-control{display:flex;gap:1rem;align-items:center;flex-wrap:wrap}.hh-input{padding:.65rem .9rem;border:1px solid #b8c9ca;border-radius:.65rem;background:white;color:#17353b;font:inherit}
.hh-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:1rem}.hh-card,.hh-section{border:1px solid #dbe5e4;background:white;border-radius:1rem;overflow:hidden;min-width:0}.hh-card{padding:1.4rem}.hh-card label{color:#576b70;font-size:.85rem}.hh-card-head{display:flex;align-items:center;gap:.5rem}.hh-icon{width:1.1rem;height:1.1rem;color:#0c8276;flex-shrink:0}.hh-number{font-size:1.75rem;font-weight:700;letter-spacing:-.04em;margin-top:.4rem;color:#173e42}
.hh-section-head{padding:1.25rem 1.5rem;border-bottom:1px solid #dbe5e4;display:flex;align-items:center;justify-content:space-between;gap:1rem}.hh-section-head h3{font-size:1.05rem;font-weight:650}
.hh-scroll{overflow:auto}.hh-table{border-collapse:collapse;width:100%;font-size:.9rem;white-space:nowrap}.hh-table th{background:#f3f7f6;color:#496267;font-size:.75rem;letter-spacing:.035em;text-align:left}.hh-table th,.hh-table td{padding:.9rem 1.25rem;border:1px solid #e1e9e8}.hh-table th:first-child,.hh-table td:first-child{border-left:0}.hh-table th:last-child,.hh-table td:last-child{border-right:0}.hh-table .num{text-align:right;font-variant-numeric:tabular-nums}
.hh-transfer{padding:1.2rem 1.5rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;border-bottom:1px solid #e1e9e8}.hh-transfer:last-child{border-bottom:0}.hh-transfer strong{color:#147868;font-size:1.2rem}.hh-muted{color:#697c80;font-size:.85rem}.hh-note{padding:1.25rem 1.5rem;color:#5b7074;font-size:.9rem}.hh-warning{padding:1rem 1.25rem;border-radius:.75rem;background:#fff3d8;color:#815512}.hh-badge{font-size:.75rem;padding:.3rem .6rem;border-radius:99px;background:#e1f2e9;color:#17644c}.hh-link{color:#0c8276;text-decoration:underline;text-underline-offset:3px}.hh-negative{color:#bb3946!important}
.hh-footer{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:.35rem 1.25rem;text-align:center;color:#697c80;font-size:.8rem;padding:1rem .75rem;min-width:0}.hh-footer nav{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:.25rem 1rem}.hh-footer a{display:inline-flex;align-items:center;gap:.4rem;min-height:2.75rem;padding:.25rem;color:inherit;text-decoration:none}.hh-footer a:hover{text-decoration:underline;text-underline-offset:.2rem}.hh-footer a:focus-visible{outline:2px solid #0d9488;outline-offset:3px;border-radius:.2rem}.hh-footer svg{width:1.05rem;height:1.05rem;flex-shrink:0}.dark .hh-footer{color:#a4bcb7}
.hh-person{display:inline-flex;align-items:center;gap:.45rem}.hh-avatar{width:1.5rem;height:1.5rem;border-radius:99px;object-fit:cover}.hh-hero .hh-avatar{width:2.2rem;height:2.2rem}
.hh-person-line{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}
.hh-form{padding:0 1.5rem}.hh-form .fi-sc-actions{padding:0}
.dark .hh-card,.dark .hh-section{background:#182728;border-color:#34494b}.dark .hh-number{color:#d8f0ec}.dark .hh-table th{background:#213738;color:#c0d9d5}.dark .hh-table th,.dark .hh-table td,.dark .hh-section-head,.dark .hh-transfer{border-color:#34494b}.dark .hh-card label,.dark .hh-muted,.dark .hh-note{color:#a4bcb7}.dark .hh-icon{color:#66dac4}
.dark .hh-transfer strong,.dark .hh-link{color:#66dac4}.dark .hh-negative{color:#ff98a1!important}
.sn-settings-tabs{border-radius:.85rem;overflow:hidden}
.sn-settings-tabs > .fi-tabs{padding:.65rem .75rem}
.sn-settings-tabs .fi-tabs-item{min-height:2.25rem}
.sn-settings-tabs .fi-section{min-width:0}.sn-settings-tabs .fi-section-header-text-ctn{width:100%;min-width:0}
.dark .sn-settings-tabs{background:#18181b}
.dark .sn-settings-tabs > .fi-tabs{border-color:#303034}
.dark .sn-settings-tabs .fi-tabs-item.fi-active{background:#27272a}
.sn-profile-tabs .fi-sc-form{gap:1.5rem}
.fi-simple-main:has(.sn-profile-tabs){background:transparent;box-shadow:none;--tw-ring-shadow:0 0 transparent;padding:0;margin:0}
.fi-simple-main-ctn:has(.sn-profile-tabs){align-items:flex-start;justify-content:center;padding:6rem 1.5rem 3rem}
.fi-simple-page:has(.sn-profile-tabs) .fi-simple-header{align-items:flex-start;text-align:start}
@media(max-width:639px){.fi-simple-main-ctn:has(.sn-profile-tabs){padding-top:4rem}.sn-settings-tabs .fi-sc-tabs-tab.fi-active{padding:1rem}}


.sn-closing-timeline{--sn-timeline-border:#dce7e5;--sn-timeline-muted:#526b69;--sn-timeline-bg:#f3f8f7;--sn-timeline-target:#e4f2ee;--sn-timeline-card:#fff;--sn-timeline-text:#183d39;border:1px solid var(--sn-timeline-border);border-radius:1rem;padding:1.25rem;background:var(--sn-timeline-bg);color:var(--sn-timeline-text);min-width:0;overflow-wrap:anywhere}
.sn-timeline-header{display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-start;justify-content:space-between;margin-bottom:1.25rem}.sn-timeline-header>div:first-child{flex:1;min-width:min(100%,15rem)}.sn-timeline-header h3{font-size:1rem;font-weight:650}.sn-timeline-header p,.sn-timeline-note,.sn-timeline-muted{font-size:.8rem;color:var(--sn-timeline-muted);line-height:1.6}.sn-timeline-header p{margin-top:.35rem;max-width:38rem}.sn-timeline-picker{display:grid;gap:.35rem;max-width:100%;min-width:0}.sn-timeline-picker label{font-size:.75rem;font-weight:600}.sn-timeline-picker input{min-width:0;color-scheme:light}
.sn-timeline-axis{position:relative;height:6.25rem;margin:.5rem .5rem 1rem}.sn-timeline-months{display:flex;height:100%;overflow:hidden;border-radius:.65rem}.sn-timeline-month{padding:.5rem .35rem;min-width:0;border-inline-end:1px dashed var(--sn-timeline-border)}.sn-timeline-month:last-child{border:0}.sn-timeline-month strong,.sn-timeline-month span{display:block;font-size:.75rem;line-height:1.5}.sn-timeline-month span{font-size:.65rem;color:var(--sn-timeline-muted)}.sn-timeline-target{background:var(--sn-timeline-target)}
.sn-timeline-track{position:absolute;inset-inline:0;top:4.25rem;height:2px;background:var(--sn-timeline-border)}.sn-timeline-reminder{--sn-event:#0f766e}.sn-timeline-closing{--sn-event:#a15c08}.sn-timeline-point{position:absolute;top:3.75rem;width:.8rem;height:.8rem;transform:translate(-50%,-50%);border-radius:50%;background:var(--sn-event);box-shadow:0 0 0 3px var(--sn-timeline-bg)}.sn-timeline-point::before{content:'';position:absolute;top:100%;left:calc(50% - .5px);height:.55rem;width:1px;background:var(--sn-event)}.sn-timeline-point.sn-timeline-closing{top:4.85rem;border-radius:.2rem}.sn-timeline-point.sn-timeline-closing::before{top:auto;bottom:100%;height:.55rem}
.sn-timeline-events{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:.75rem;list-style:none;padding:0;margin:0}.sn-timeline-event{min-width:0;padding:1rem;border:1px solid var(--sn-timeline-border);border-inline-start:3px solid var(--sn-event);border-radius:.65rem;background:var(--sn-timeline-card);display:grid;gap:.4rem}.sn-timeline-event strong{display:flex;align-items:center;gap:.5rem;font-size:.8rem}.sn-timeline-swatch{flex:none;width:.55rem;height:.55rem;border-radius:50%;background:var(--sn-event)}.sn-timeline-closing .sn-timeline-swatch{border-radius:.1rem}.sn-timeline-event time{font-weight:650;font-size:.95rem;font-variant-numeric:tabular-nums}.sn-timeline-clamped{font-size:.7rem;color:var(--sn-timeline-muted)}.sn-timeline-note,.sn-timeline-muted{margin-top:.75rem}.sn-timeline-warning{border-inline-start:3px solid #d97706;padding:.65rem .8rem;margin-bottom:.75rem;color:#92400e;background:#fffbeb;border-radius:.35rem;font-size:.8rem}
.dark .sn-closing-timeline{--sn-timeline-border:#354643;--sn-timeline-muted:#adbfba;--sn-timeline-bg:#172320;--sn-timeline-target:#203d35;--sn-timeline-card:#1c2d27;--sn-timeline-text:#e5f1ed}.dark .sn-timeline-reminder{--sn-event:#5eead4}.dark .sn-timeline-closing{--sn-event:#fbbf24}.dark .sn-timeline-picker input{color-scheme:dark}.dark .sn-timeline-warning{background:#3a2b17;color:#fde68a}
@media(max-width:639px){.sn-closing-timeline{padding:1rem}.sn-timeline-picker{width:100%}.sn-timeline-axis{margin-inline:.35rem}.sn-timeline-month span{font-size:.6rem}}

.hh-payments{display:grid;gap:1rem;min-width:0}
.hh-payment-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,28rem),1fr));gap:1rem;align-items:stretch}
.hh-payment-card{display:flex;flex-direction:column;min-width:0;border:1px solid #dbe5e4;border-top:3px solid #0d9488;border-radius:.85rem;background:#fff;overflow:hidden}
.hh-payment-head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1.5rem;padding:1.25rem}
.hh-payment-route{display:flex;align-items:center;gap:1rem;min-width:0;flex:1 1 16rem}
.hh-payment-person{display:grid;gap:.4rem;min-width:0;flex:1}.hh-payment-person .hh-person{font-size:.95rem;font-weight:600;overflow-wrap:anywhere}.hh-payment-person .hh-avatar{flex-shrink:0}
.hh-payment-label{display:block;font-size:.75rem;font-weight:500;line-height:1.5;color:#697c80}
.hh-payment-arrow{color:#0d9488;font-size:1.5rem;flex-shrink:0}
.hh-payment-sign{display:inline-block;flex-shrink:0;width:1rem;color:#0d9488;font-weight:700}.hh-payment-equation-total{border-top:2px solid #dbe5e4;padding-top:.9rem;margin-top:auto;align-items:center}.hh-payment-equation-total dt{font-weight:650}.hh-payment-equation-total strong{font-size:1.6rem;font-weight:750;line-height:1.2;letter-spacing:-.035em;color:#0f766e}
.hh-payment-breakdown{display:flex;flex-direction:column;flex:1;padding:1rem 1.25rem;border-top:1px solid #e1e9e8}.hh-payment-breakdown dl{display:flex;flex-direction:column;flex:1;gap:.6rem;margin-top:.65rem}.hh-payment-breakdown dl>div{display:flex;justify-content:space-between;gap:1.25rem;font-size:.85rem}.hh-payment-breakdown dt{display:flex;gap:.4rem;min-width:0;overflow-wrap:anywhere}.hh-payment-breakdown dd{white-space:nowrap;font-variant-numeric:tabular-nums}
.hh-payment-reference{display:grid;gap:.25rem;padding:.85rem 1.25rem;background:#f3f7f6;font-size:.85rem;overflow-wrap:anywhere}
.hh-payment-help{font-size:.8rem;color:#697c80}.hh-payment-help summary{cursor:pointer;width:fit-content;border-radius:.25rem}.hh-payment-help summary:focus-visible{outline:2px solid #0d9488;outline-offset:4px}.hh-payment-help p{margin-top:.65rem;line-height:1.6}
.hh-payment-empty{display:flex;align-items:center;gap:.75rem;padding:1.25rem;border:1px dashed #b8c9ca;border-radius:.85rem;font-size:.9rem}
.dark .hh-payment-card{background:#1c1c1f;border-color:#36383b;border-top-color:#2dd4bf}.dark .hh-payment-breakdown{border-color:#36383b}.dark .hh-payment-reference{background:#232729}.dark .hh-payment-label,.dark .hh-payment-help{color:#a4bcb7}.dark .hh-payment-equation-total{border-color:#36383b}.dark .hh-payment-equation-total strong,.dark .hh-payment-sign,.dark .hh-payment-arrow{color:#5eead4}.dark .hh-payment-empty{border-color:#34494b}

.hh-cost-share{display:flex;flex-direction:column;gap:.3rem;min-width:12rem;white-space:normal;font-variant-numeric:tabular-nums}.hh-cost-share>strong{font-size:1.1rem;color:#0f766e}.hh-cost-funded,.hh-cost-assigned,.hh-cost-funding>div{display:flex;justify-content:space-between;gap:1rem;font-size:.8rem}.hh-cost-funded{margin-top:.4rem;color:#697c80}.hh-cost-assigned{border-top:1px solid #dbe5e4;padding-top:.4rem}.hh-cost-funding{display:grid;gap:.5rem;min-width:11rem;font-variant-numeric:tabular-nums}.hh-cost-funding>div{color:#697c80}.hh-cost-funding .hh-cost-remainder{color:#0f766e;border-top:1px solid #dbe5e4;padding-top:.5rem}.dark .hh-cost-share>strong,.dark .hh-cost-funding .hh-cost-remainder{color:#5eead4}.dark .hh-cost-funded,.dark .hh-cost-funding>div{color:#a4bcb7}.dark .hh-cost-assigned,.dark .hh-cost-funding .hh-cost-remainder{border-color:#36383b}

.hh-account-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:1rem;padding:0 1.5rem 1.5rem}.hh-account-panel{border:1px solid #dbe5e4;border-radius:.75rem;overflow:hidden;min-width:0}.hh-account-panel>h3{padding:1rem 1.25rem;background:#f3f7f6;font-weight:650}.hh-account-panel>.hh-calculation{padding:1rem 1.25rem}.hh-account-panel>p{padding:1rem 1.25rem}.hh-account-calculation{padding:1.25rem 1.5rem;display:grid;gap:1rem}.hh-account-origin{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex-wrap:wrap;padding:.85rem 1rem;border-radius:.5rem;background:#f3f7f6;font-size:.85rem}.hh-account-origin strong{font-variant-numeric:tabular-nums;white-space:nowrap}.hh-calculation{margin:0;display:grid;gap:.65rem}.hh-calculation>div{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:baseline;gap:1rem}.hh-calculation dt{font-size:.875rem}.hh-calculation dd{margin:0;text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;font-weight:600}.hh-calculation-total{border-top:1px solid #9bb3af;padding-top:.85rem;font-weight:700}.hh-calculation-total dd{border-bottom:3px double #9bb3af;padding-bottom:.35rem}.hh-calculation-final{background:#edf7f3;padding:.85rem;border-radius:.5rem}.hh-table tfoot th{border-top:1px solid #9bb3af;border-bottom:3px double #9bb3af;font-weight:700}.dark .hh-account-panel{border-color:#34494b}.dark .hh-account-origin,.dark .hh-account-panel>h3{background:#213738;color:#c0d9d5}.dark .hh-calculation-final{background:#213738}

/* Let the section wrap its cards even inside a fixed-height dashboard cell. */
.hh-dashboard .hh-widget-body > .fi-wi-widget.hh-personal-widget { height: auto; flex: none; }
.hh-dashboard .fi-wi-widget.hh-personal-widget > .fi-section { flex: none; min-height: auto; height: auto; }
.hh-personal-overview { container-type: inline-size; display: grid; gap: 1.5rem; min-width: 0; }
.hh-personal-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 28rem), 1fr)); align-items: stretch; gap: 1.25rem; }
.hh-personal-card { min-width: 0; border: 1px solid #dbe5e4; border-radius: 1rem; background: #fff; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 2px 8px rgb(15 23 42 / .03); }
.hh-personal-head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .75rem; padding: 1.25rem; border-bottom: 1px solid #dbe5e4; background: #f6f9f8; }
.hh-personal-head .hh-person { font-size: 1.05rem; gap: .75rem; }
.hh-personal-head .hh-avatar { width: 2.5rem; height: 2.5rem; }
.hh-personal-head .hh-link { text-decoration: none; }
.hh-personal-period { padding: .3rem .65rem; border: 1px solid #dbe5e4; border-radius: 99px; font-size: .75rem; color: #5b7074; white-space: nowrap; }
.hh-personal-month, .hh-personal-account { padding: 1.25rem; }
.hh-personal-card h3 { margin: 0 0 1.25rem; font-size: .75rem; letter-spacing: .06em; text-transform: uppercase; font-weight: 600; color: #5b7074; }
.hh-personal-card .hh-calculation { gap: 1rem; }
.hh-personal-card .hh-calculation > div { gap: 1.5rem; }
.hh-personal-card .hh-calculation dt { line-height: 1.6; }
.hh-personal-card .hh-calculation-total { margin-top: .25rem; padding-top: 1.25rem; }
.hh-personal-card .hh-calculation-total dd { font-size: 1.15rem; }
.hh-personal-account { border-top: 1px solid #dbe5e4; background: #f6f9f8; flex: 1; }
.hh-personal-start { display: flex; justify-content: space-between; align-items: center; gap: 1rem; font-size: .85rem; }
.hh-personal-start small { display: block; margin-top: .35rem; color: #697c80; }
.hh-personal-start strong { white-space: nowrap; font-variant-numeric: tabular-nums; }
.hh-personal-result { display: grid; gap: .5rem; padding: 1.1rem 1.25rem; margin: 1.25rem 0 .75rem; border: 1px solid #cce8df; border-radius: .75rem; background: #eaf6f0; }
.hh-personal-result > span { font-size: .85rem; color: #5b7074; }
.hh-personal-result > strong { width: fit-content; font-size: 1.85rem; line-height: 1.3; font-weight: 700; font-variant-numeric: tabular-nums; letter-spacing: -.035em; color: #0f766e; }
.hh-personal-disclosure { min-width: 0; font-size: .85rem; }
.hh-personal-disclosure > summary { width: fit-content; cursor: pointer; color: #0c8276; padding: .5rem 0; font-weight: 500; }
.hh-personal-disclosure > summary:focus-visible { outline: 2px solid #14b8a6; outline-offset: 4px; border-radius: .25rem; }
.hh-personal-disclosure > .hh-account-calculation { padding: 1.25rem 0 0; }
.hh-personal-empty { display: flex; align-items: start; gap: 1rem; }
.hh-personal-empty h3 { margin-bottom: .5rem; }
.hh-personal-empty p { color: #697c80; font-size: .85rem; line-height: 1.7; margin-bottom: 1rem; }
.hh-personal-empty .hh-icon { margin-top: .15rem; }
.hh-personal-help p { margin-top: .75rem; line-height: 1.7; max-width: 75ch; }
.hh-personal-table > .fi-ta { margin-top: 1rem; }
.dark .hh-personal-card { background: #18181b; border-color: #36383b; }
.dark .hh-personal-head, .dark .hh-personal-account { border-color: #36383b; background: #202425; }
.dark .hh-personal-period { border-color: #3a4645; color: #a4bcb7; }
.dark .hh-personal-result { background: #193b34; border-color: #2b554a; }
.dark .hh-personal-result > strong { color: #5eead4; }
.dark .hh-personal-account { background: #202425; }
.dark .hh-personal-card h3, .dark .hh-personal-start small, .dark .hh-personal-result > span, .dark .hh-personal-empty p { color: #a4bcb7; }
.dark .hh-personal-disclosure > summary { color: #66dac4; }
@container (max-width: 380px) {
    .hh-personal-head, .hh-personal-month, .hh-personal-account { padding: 1rem; }
    .hh-personal-card .hh-calculation > div { gap: .75rem; }
    .hh-personal-card .hh-calculation-total dd { font-size: 1rem; }
}

.hh-personal-footer { display: flex; flex-wrap: wrap; align-items: start; column-gap: 1.5rem; row-gap: .5rem; border-top: 1px solid #dbe5e4; padding-top: .75rem; }
.hh-personal-footer > details[open] { flex-basis: 100%; }
.dark .hh-personal-footer { border-color: #36383b; }
.hh-calculation > .hh-reserve-item { padding-inline-start: 1rem; border-inline-start: 2px solid #dbe5e4; color: #697c80; }
.hh-calculation > .hh-reserve-item dt, .hh-calculation > .hh-reserve-item dd { font-size: .8rem; font-weight: 400; overflow-wrap: anywhere; }
.dark .hh-calculation > .hh-reserve-item { border-color: #34494b; color: #a4bcb7; }
.hh-savings-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:1rem;align-items:start}
.hh-savings-holders{border-top:1px solid #dbe5e4;padding-top:1rem}.hh-savings-holders h4{font-size:.8rem;font-weight:600;margin-bottom:.75rem}
.hh-savings-explanation{font-size:.85rem;line-height:1.7;margin-top:1rem}.hh-savings-explanation summary{cursor:pointer;color:#0c8276;width:fit-content}.hh-savings-explanation summary:focus-visible{outline:2px solid #14b8a6;outline-offset:4px}.hh-savings-explanation p{margin-top:.75rem;max-width:90ch}
.dark .hh-savings-holders{border-color:#34494b}.dark .hh-savings-explanation summary{color:#66dac4}

/* Contain wide tables and month shortcuts; surrounding text always follows the page width. */
.hh-scroll{min-width:0;max-width:100%;overscroll-behavior-x:contain}
.hh-hero,.hh-note,.hh-muted,.hh-section-head,.hh-dashboard-hint{overflow-wrap:anywhere}
.hh-section-head{flex-wrap:wrap}.hh-person{min-width:0;overflow-wrap:anywhere}.hh-avatar{flex-shrink:0}
.hh-personal-card,.hh-payment-card{container-type:inline-size}
.hh-personal-card .hh-calculation>div{grid-template-columns:repeat(2,minmax(0,1fr))}
.hh-personal-card .hh-calculation dd{min-width:0;white-space:normal;overflow-wrap:anywhere}
@media(max-width:639px){
    .hh-hero{padding:1.25rem;gap:1.25rem}.hh-hero h2{font-size:1.5rem}
    .hh-month-picker{display:grid;grid-template-columns:auto minmax(0,1fr) minmax(0,.8fr) auto;gap:.5rem;width:100%}
    .hh-month-picker label{min-width:0;overflow-wrap:anywhere}.hh-month-picker .hh-input{width:100%;min-width:0;padding-inline:.4rem}
    .hh-month-picker:has(input[type=month]){grid-template-columns:auto minmax(0,1fr) auto}
    .hh-month-arrow{min-width:2.75rem;min-height:2.75rem}.hh-month-shortcuts a{display:inline-flex;align-items:center;min-height:2.75rem}
    .hh-section-head,.hh-note{padding:1rem}.hh-account-grid{padding:0 1rem 1rem}.hh-account-calculation{padding:1rem}
    .hh-control .fi-btn{min-height:2.75rem;max-width:100%;white-space:normal}
    .hh-input{max-width:100%;min-height:2.75rem}
}
@media(max-width:479px){
    .hh-month-picker:has(select){grid-template-columns:2.75rem minmax(0,1fr) 2.75rem;align-items:center}
    .hh-month-picker:has(select) label{grid-column:2}
    .hh-month-picker:has(select) label:nth-of-type(1){grid-row:1}
    .hh-month-picker:has(select) label:nth-of-type(2){grid-row:2}
    .hh-month-picker:has(select) .hh-month-arrow:first-child{grid-column:1;grid-row:1 / span 2}
    .hh-month-picker:has(select) .hh-month-arrow:last-child{grid-column:3;grid-row:1 / span 2}
}
@container(max-width:380px){
    .hh-payment-head,.hh-payment-breakdown,.hh-payment-reference{padding:1rem}
    .hh-payment-route{flex-direction:column;align-items:stretch;gap:.75rem;flex-basis:100%}
    .hh-payment-arrow{align-self:center;transform:rotate(90deg)}
    .hh-payment-breakdown dl>div{flex-direction:column;align-items:stretch;gap:.35rem}
    .hh-payment-breakdown dd{text-align:right}.hh-payment-equation-total strong{font-size:1.4rem}
    .hh-personal-card .hh-calculation>div{grid-template-columns:minmax(0,1fr);gap:.25rem}
    .hh-personal-start{flex-wrap:wrap}.hh-personal-result{padding:1rem}
    .hh-personal-result>strong{font-size:1.5rem;max-width:100%;overflow-wrap:anywhere}
}
</style>
