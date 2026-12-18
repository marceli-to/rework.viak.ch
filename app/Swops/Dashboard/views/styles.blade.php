{{-- The dashboard's styles: mockup v5's CSS (dashboard-mockup/v5 in viak-docs) without its mockup bar. Plain CSS, no build step. --}}
<style>
:root{
  --black:#000;--white:#fff;
  --teal:#46baba;--teal-ink:#1d7a7a;--teal-wash:#f1f9f9;
  --g200:#eeeeee;--g400:#969696;--g600:#505050;
  --warn:#ff944f;
  --font:effra,'Hanken Grotesk',ui-sans-serif,system-ui,-apple-system,'Helvetica Neue',sans-serif;
}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
body{margin:0;background:var(--white);color:var(--black);font-family:var(--font);font-size:16px;line-height:1.4;font-variant-numeric:tabular-nums}
a{color:inherit;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}
a:hover{color:var(--teal-ink)}
:focus-visible{outline:2px solid var(--black);outline-offset:2px}
button{font:inherit;color:inherit}
.wrap{max-width:1360px;margin:0 auto;padding:0 32px}

/* Page header */
.site{border-bottom:1px solid var(--black)}
.site .wrap{display:flex;align-items:baseline;flex-wrap:wrap;gap:8px 40px;padding-top:22px;padding-bottom:16px}
.brand{font-weight:700;font-size:24px;color:var(--teal);text-decoration:none}
.brand:hover{color:var(--teal-ink)}
.site .out{margin-left:auto;font-size:15px}

/* Intro on the list */
.intro{padding-top:36px;padding-bottom:28px}
h1{font-size:28px;line-height:1.15;margin:0 0 10px;font-weight:700}
.stand{color:var(--g600);font-size:14px;margin:0}

/* Two lists: Offen and Erledigt, with the search on the right */
.bar{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px 32px;border-bottom:1px solid var(--black)}
.tabs{display:flex;gap:0 32px}
.tabs a{display:inline-block;border-bottom:3px solid transparent;margin-bottom:-1px;padding:10px 0 8px;font-size:18px;text-decoration:none}
.tabs a[aria-current="page"]{font-weight:700;border-bottom-color:var(--black)}
.tabs a:hover{color:var(--black);border-bottom-color:var(--g400)}
.tabs a[aria-current="page"]:hover{border-bottom-color:var(--black)}
.n{color:var(--g600);font-weight:400;margin-left:6px;font-size:.88em}
.search{display:flex;align-items:center;gap:8px;padding-bottom:8px;font-size:14px;color:var(--g600)}
.search input{font:inherit;font-size:15px;color:var(--black);width:min(300px,60vw);padding:6px 10px;border:1px solid var(--g400);border-radius:4px;background:var(--white)}
.search input:focus{outline:2px solid var(--black);outline-offset:0;border-color:var(--black)}
/* Filters inside Offen: chips that narrow the list */
.chips{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:14px 0 4px}
.chips .lbl{font-size:13px;color:var(--g600);margin-right:4px}
.chips a{background:var(--white);border:1px solid var(--g400);border-radius:999px;padding:3px 12px;font-size:14px;text-decoration:none;color:var(--black)}
.chips a:hover{border-color:var(--black);color:var(--black)}
.chips a[aria-current="true"]{background:var(--black);border-color:var(--black);color:var(--white)}
.chips a[aria-current="true"] .n{color:#c8c8c8}
.chips a[aria-current="true"]:hover{color:var(--white)}
.chips .stuck-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--warn);margin-right:6px;vertical-align:1px}
.found{font-size:14px;color:var(--g600);padding:14px 0 4px;margin:0}
div[data-live]{display:contents}    /* the live search's wrappers take no part in the layout */

/* Order list */
.cols,.row{display:grid;grid-template-columns:112px minmax(140px,1fr) minmax(170px,1.15fr) 310px minmax(220px,1.5fr) 96px;column-gap:24px}
.cols{font-size:13px;color:var(--g600);padding:16px 0 8px;border-bottom:1px solid var(--g200);position:sticky;top:0;background:var(--white);z-index:2}
.cols .steps{font-size:12px;display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:4px}
.cols .r,.amount{text-align:right}
/* Sortable column heads: the active one is bold with an arrow */
.cols .sort{color:inherit;text-decoration:none;display:inline-flex;align-items:baseline;gap:5px}
.cols .r .sort{flex-direction:row-reverse}
.cols .sort:hover{color:var(--black);text-decoration:underline;text-underline-offset:3px}
.cols .sort .arr{display:inline-block;width:10px;font-size:11px;color:var(--g400)}
.cols .sort.on{color:var(--black);font-weight:700}
.cols .sort.on .arr{color:var(--black)}
.vh{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
/* labels that only the narrow layout needs, where the column heads are hidden */
.nl{display:none}
.sortsel{display:none;align-items:center;gap:8px;font-size:14px;color:var(--g600);padding:12px 0 0}
.sortsel select{font:inherit;font-size:15px;color:var(--black);padding:4px 6px;border:1px solid var(--g400);border-radius:4px;background:var(--white)}
/* Paging in Erledigt */
.pager{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 24px;padding:18px 0 0;font-size:14px;color:var(--g600)}
.pager .pages{display:flex;flex-wrap:wrap;gap:4px}
.pager a,.pager .off{display:inline-block;text-align:center;background:var(--white);border:1px solid var(--g400);border-radius:4px;min-width:34px;padding:4px 10px;font-size:14px;color:var(--black);text-decoration:none}
.pager a:hover{border-color:var(--black);color:var(--black)}
.pager a[aria-current="page"]{background:var(--black);border-color:var(--black);color:var(--white)}
.pager a[aria-current="page"]:hover{color:var(--white)}
.pager .off{color:var(--g400)}
.row{padding:16px 0;border-bottom:1px solid var(--g200);align-items:start;position:relative;font-size:15px}
.row.is-stuck::before{content:"";position:absolute;left:-14px;top:16px;bottom:16px;width:4px;border-radius:2px;background:var(--warn)}
.num a{font-weight:700;text-decoration:none}
.num a:hover{text-decoration:underline}
.sub{display:block;color:var(--g600);font-size:13px}
.lines{grid-column:3 / span 2;display:grid;grid-template-columns:subgrid;row-gap:14px}
.now .chip{margin-right:6px}
.now b{font-weight:700}
.now.done .txt{color:var(--g600)}

/* Chips: who did it or whose turn it is */
.chip{display:inline-block;font-size:12.5px;line-height:1.55;padding:0 8px;border-radius:999px;white-space:nowrap;background:var(--g200);color:var(--black);vertical-align:1px}
.chip.team{background:var(--black);color:var(--white)}
.chip.so{background:var(--teal)}
.chip.claude{background:var(--white);box-shadow:inset 0 0 0 1.5px var(--teal)}

/* The step track */
.track{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:4px;padding-top:9px}
.seg{display:block;height:10px;border-radius:2px;background:var(--g200)}
.seg.done{background:var(--black)}
.seg.so{background:var(--teal)}
.seg.wait{background:var(--white);box-shadow:inset 0 0 0 2px var(--black)}
.seg.stuck{background:var(--warn)}
.seg.todo{background:var(--g200)}
.seg.manual{background:repeating-linear-gradient(135deg,#d2d2d2 0 2px,var(--white) 2px 5px);box-shadow:inset 0 0 0 1px #d2d2d2}

.legend{display:flex;flex-wrap:wrap;gap:10px 24px;font-size:13px;color:var(--g600);padding:18px 0 56px}
.legend span{display:inline-flex;align-items:center;gap:8px}
.legend .seg{width:26px}
.empty{padding:32px 0;font-size:16px;color:var(--g600);max-width:64ch;margin:0}

/* One order */
.back{display:inline-block;margin-top:28px;font-size:15px}
.dhead h1{margin:10px 0 6px}
.dhead .who{font-size:18px;margin:0}
.now-big{font-size:20px;margin:20px 0 0;max-width:72ch}
.now-big .chip{font-size:14px;margin-right:8px;vertical-align:2px}
.now-big .k{display:block;font-size:13px;color:var(--g600);margin-bottom:6px}
.now-big.stuck{border-left:4px solid var(--warn);padding-left:14px}
.now-big.done{color:var(--g600)}
.facts{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:16px 32px;border-top:1px solid var(--black);margin-top:28px;padding-top:14px;font-size:16px}
.facts .k{display:block;font-size:13px;color:var(--g600);margin-bottom:2px}
.facts div{min-width:0;overflow-wrap:anywhere}
.sec{font-size:20px;font-weight:700;margin:48px 0 0;padding-bottom:10px;border-bottom:1px solid var(--black)}
.line{padding:18px 0 24px;border-bottom:1px solid var(--g200)}
.line-title{font-weight:700;font-size:18px;margin:0}
.line-sub{color:var(--g600);font-size:15px;margin:2px 0 0}
.badges{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
.badge{font-size:13px;background:var(--g200);padding:2px 8px;border-radius:3px}
.track-lg{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin-top:22px;align-items:start}
.track-lg .seg{height:12px}
.step{display:block;min-width:0}
.step > span{display:block}
.step .name{font-weight:700;font-size:15px;margin-top:10px}
.step .state{font-size:13px;color:var(--g600)}
.step .real{font-size:14px;margin-top:4px}
.step.manual,.step.approval{grid-column:span 3}
.step .hint{font-size:13.5px;color:var(--g600);margin-top:4px}
.step .hint.warn{color:var(--black);border-left:3px solid var(--warn);padding-left:8px}
.step form{margin:0}
.act{margin-top:10px;background:var(--black);color:var(--white);border:1px solid var(--black);border-radius:4px;padding:7px 14px;font-size:15px;cursor:pointer}
.act:hover{background:var(--teal-ink);border-color:var(--teal-ink)}
.act[disabled]{background:var(--g200);border-color:var(--g200);color:var(--g600);cursor:not-allowed}
.evdec.in-step{margin:8px 0 0}
.confirm{padding:16px 20px 20px}
.confirm p{margin:0 0 8px;font-size:16px}
.flash{margin:16px 0 0;padding:10px 14px;font-size:15px;border-left:4px solid var(--teal);background:var(--teal-wash);max-width:72ch}
.flash.error{border-left-color:var(--warn);background:#fff4ec}
.stand.low{color:var(--black);border-left:4px solid var(--warn);padding-left:10px;margin-top:8px}
/* A step with decisions is a button that opens them */
button.step{width:100%;text-align:left;background:none;border:0;margin:0;padding:0 0 6px;cursor:pointer;border-radius:2px}
button.step .declink{margin-top:8px;font-size:13.5px;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}
button.step:hover .declink{color:var(--teal-ink)}
button.step:focus-visible{outline-offset:4px}

.cols2{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:56px;align-items:start}
.hist{list-style:none;margin:0;padding:0}
.hist li{display:grid;grid-template-columns:96px 112px minmax(0,1fr);gap:14px;padding:11px 10px;border-bottom:1px solid var(--g200);font-size:15px}
.hist .when{color:var(--g600);font-size:13px;padding-top:2px}
.hist .when b{display:block;color:var(--black);font-weight:500;font-size:14px}
.evdec{display:inline;background:none;border:0;padding:0;margin-left:8px;cursor:pointer;font-size:13.5px;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}
.evdec:hover{color:var(--teal-ink)}
details.mail{margin-top:6px}
details.mail summary{cursor:pointer;font-size:13.5px;text-decoration:underline;text-underline-offset:3px;width:max-content}
.mailbox{margin-top:8px;border:1px solid var(--g400);background:var(--white);padding:12px 14px;font-size:14px;white-space:pre-wrap;max-width:64ch}
.mailbox .mh{display:block;color:var(--g600);font-size:13px}
.mailbox .mb{display:block;margin-top:10px}
.aside{padding-top:48px}
.aside h3{font-size:16px;margin:0;padding-bottom:8px;border-bottom:1px solid var(--black)}
.aside ul{list-style:none;padding:0;margin:0 0 8px}
.aside li{padding:9px 0;border-bottom:1px solid var(--g200);font-size:15px}

/* Decisions overlay */
.dec-pop{width:min(600px,calc(100vw - 32px));max-height:calc(100vh - 64px);overflow:auto;margin:auto;padding:0;border:1px solid var(--black);border-radius:6px;background:var(--white);color:var(--black);box-shadow:0 18px 48px rgba(0,0,0,.2)}
.dec-pop::backdrop{background:rgba(0,0,0,.28)}
.pop-h{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding:18px 20px 12px;border-bottom:1px solid var(--black)}
.pop-h h3{margin:0;font-size:18px;line-height:1.25}
.pop-sub{margin:2px 0 0;color:var(--g600);font-size:14px}
.pop-x{flex:none;background:var(--white);border:1px solid var(--black);border-radius:999px;padding:3px 12px;cursor:pointer;font-size:13px}
.pop-x:hover{background:var(--black);color:var(--white)}
.pop-note{margin:0;padding:10px 20px;font-size:13.5px;color:var(--g600);border-bottom:1px solid var(--g200)}
.decs{list-style:none;margin:0;padding:0}
.dec{padding:12px 20px 14px;border-bottom:1px solid var(--g200)}
.dec.would{background:var(--teal-wash)}
.dec-h{display:flex;flex-wrap:wrap;gap:4px 12px;align-items:baseline;font-size:13px;color:var(--g600)}
.dec-h .rule{color:var(--black);font-weight:700}
.dec-h .chip{vertical-align:0}
.dec-r b{font-weight:500;color:var(--black)}
.tag{font-size:12px;line-height:1.55;padding:0 8px;border-radius:999px;box-shadow:inset 0 0 0 1.5px var(--teal);background:var(--white);color:var(--black)}
.dec-t{margin:4px 0 0;font-size:15.5px}
.dec-c{margin:3px 0 0;font-size:14px;color:var(--teal-ink);font-weight:500}
.dec-r{margin:3px 0 0;font-size:13.5px;color:var(--g600)}
.dec-r code{font-family:ui-monospace,Consolas,Menlo,monospace;font-size:12.5px}
.folded{padding:10px 20px 12px}
.folded summary{cursor:pointer;font-size:14px;color:var(--g600)}
.folded .decs{margin-top:6px}
.folded .dec{padding-left:0;padding-right:0}
.folded .dec:last-child{border-bottom:0}

@media (max-width:1260px){
  .cols{display:none}
  .sortsel{display:flex}
  .nl{display:inline;color:var(--g600)}
  .row{grid-template-columns:minmax(0,1fr) minmax(0,1fr);row-gap:10px}
  .lines{grid-column:1 / -1;grid-template-columns:minmax(0,1fr) minmax(220px,300px)}
  .now{grid-column:1 / -1}
  .amount{text-align:left}
  .facts{grid-template-columns:repeat(2,minmax(0,1fr))}
  .cols2{grid-template-columns:1fr}
  .aside{padding-top:0}
}
@media (max-width:640px){
  .wrap{padding:0 18px}
  .lines{grid-template-columns:1fr;row-gap:6px}
  .track-lg{grid-template-columns:1fr;gap:18px}
  .step.manual,.step.approval{grid-column:auto}
  .hist li{grid-template-columns:1fr;gap:4px}
  .row.is-stuck::before{left:-10px}
  .pop-h,.dec,.pop-note{padding-left:16px;padding-right:16px}
}
</style>
