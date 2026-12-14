@extends('layouts.app')
 
@section('title', 'Haoyou Educator — Les Mandarin Terbaik | Game Based Learning Chinese Course')
 
@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,800&family=Nunito:wght@400;600;800&display=swap" rel="stylesheet">
<style>
  /* Semua class diawali "hy-" dan di-scope di .hy supaya tidak bentrok dengan Tailwind / layout */
  html{ scroll-behavior:smooth; scroll-padding-top:90px; }
  .hy{
    --cream:#FFFAF2; --yellow:#FFD84D; --ink:#D5DFCC; --deep:#2F4B3B;
    --soft:color-mix(in srgb,#FFD84D 30%,#FFFAF2);

    /* Warna lama (dipertahankan) */
    --sun:#FBF0BE; --pink:#EE9F8F; --mint:#A9D8B8; --lav:#F6F1E3;
    --sky:#9CC9D6; --tan:#E2BC95;

    /* ===== BARU: neon senada hijau + sage untuk frame foto ===== */
    --frame:#A9C4AE;         /* sage lembut untuk pinggiran foto */

    /* Pendukung */
    --ink2:#3F6B52; --text:#FFFBF0; --muted:#DCEBD9; --dark:#335A45;

    background:var(--cream); color:var(--deep); font-family:'Nunito',system-ui,sans-serif; line-height:1.65; overflow-x:hidden;
  }
  .hy *, .hy *::before, .hy *::after{ box-sizing:border-box; }
  .hy h1,.hy h2,.hy h3,.hy .hy-f{ font-family:'Bricolage Grotesque',sans-serif; }
  .hy a{ text-decoration:none; }
  .hy img{ max-width:100%; }
  .hy-wrap{ max-width:1180px; margin:0 auto; padding:0 24px; }
  .hy a:focus-visible,.hy button:focus-visible{ outline:3px solid var(--deep); outline-offset:3px; }
  .hy-footer a:focus-visible{ outline-color:var(--cream); }
 
  /* ---------- Header ---------- */
  .hy-header{ position:sticky; top:0; z-index:30; background:var(--cream); }
  .hy-nav{ display:flex; align-items:center; gap:24px; padding:12px 0; position:relative; }
  .hy-logo{ display:flex; align-items:center; gap:12px; color:var(--deep); }
  .hy-logo img{ width:52px; height:52px; object-fit:contain; background:#fff; border-radius:50%; padding:4px; }
  .hy-logo b{ display:block; font:800 18px/1.1 'Bricolage Grotesque',sans-serif; }
  .hy-logo small{ font-size:11px; color:var(--deep); opacity:.75; }
  .hy-links{ display:flex; gap:24px; list-style:none; margin:0 auto 0 auto; padding:0; }
  .hy-links a{ color:var(--deep); font-weight:600; font-size:15px; }
  .hy-links a:hover{ color:var(--deep); text-decoration:underline; }
  .hy-m-only{ display:none; }
  .hy-actions{ display:flex; gap:10px; }
  .hy-burger{ display:none; background:none; border:2px solid var(--deep); color:var(--deep); border-radius:12px; width:44px; height:44px; font-size:22px; cursor:pointer; }
 
  .hy-btn{ display:inline-block; padding:13px 26px; border-radius:999px; font:800 15px 'Nunito',sans-serif; border:2px solid var(--deep); transition:transform .15s; cursor:pointer; }
  .hy-btn:hover{ transform:translateY(-2px); }
  .hy-btn.fill{ background:var(--sun); color:var(--deep); border-color:var(--deep); box-shadow:0 5px 0 var(--deep); }
  .hy-btn.line{ color:var(--deep); border-color:var(--deep); background:transparent; }
  .hy-btn.line:hover{ background:var(--sun); }
  .hy-btn.sm{ padding:10px 20px; font-size:14px; }
  .hy-header .hy-btn.fill{ background:var(--deep); color:var(--yellow); border-color:var(--deep); box-shadow:0 4px 0 var(--ink); }
 
  /* ---------- Hero ---------- */
  .hy-herobg{ background:var(--cream); }
  .hy-hero{ display:grid; grid-template-columns:1.1fr .9fr; gap:56px; align-items:center; padding:56px 0 96px; }
  .hy-tag{ display:inline-flex; gap:8px; background:var(--ink); border-radius:999px; padding:7px 16px; font-weight:800; font-size:13px; color:var(--deep); margin-bottom:22px; }
  .hy-hero h1{ font:800 clamp(36px,5.4vw,66px)/1.06 'Bricolage Grotesque',sans-serif; color:var(--deep); letter-spacing:-.02em; margin:0; }

  /* "nggak berani" — highlight kuning soft */
  .hy mark{ background:color-mix(in srgb,#FFD84D 60%,#FFFAF2); color:var(--deep); padding:0 10px; border-radius:8px; -webkit-box-decoration-break:clone; box-decoration-break:clone; }
  .hy-lead{ max-width:520px; margin:26px 0 22px; font-size:18px; }
  .hy-quote{ display:inline-block; border-left:6px solid var(--ink); padding:4px 0 4px 18px; font:500 21px/1.35 'Bricolage Grotesque',sans-serif; color:var(--deep); margin:0 0 34px; }
  .hy-cta{ display:flex; gap:14px; flex-wrap:wrap; }
  .hy-cta .hy-btn.fill{ background:var(--deep); color:var(--cream); border-color:var(--deep); box-shadow:0 5px 0 var(--ink); }
  .hy-cta .hy-btn.line{ background:var(--sun); color:var(--deep); border-color:var(--deep); }
  .hy-cta .hy-btn.line:hover{ background:var(--cream); }

  /* Foto hero: pinggiran dibuat lembut & senada (sage + pale lime), tidak kontras */
  .hy-pics{ position:relative; max-width:470px; width:100%; justify-self:center; }
  .hy-pics::before{ content:""; position:absolute; inset:26px -22px -22px 26px; background:linear-gradient(160deg,#FFE27A,#FFE27A); border-radius:200px 200px 28px 28px; }
  .hy-pics > video, .hy-pics > img{ position:relative; display:block; width:100%; aspect-ratio:4/4.6; object-fit:cover; border-radius:200px 200px 28px 28px; border:6px solid var(--yellow); box-shadow:0 18px 40px rgba(47,75,59,.18); }
  .hy-chip{ position:absolute; z-index:2; background:var(--cream); color:var(--deep); border:2px solid var(--deep); border-radius:999px; padding:10px 18px; font-weight:800; font-size:14px; display:flex; gap:10px; align-items:center; }
  .hy-chip em{ font:normal 800 22px 'Bricolage Grotesque',serif; color:var(--deep); }
  .hy-c1{ left:-46px; top:22%; }
  .hy-c2{ right:-34px; bottom:14%; }
  .hy-c3{ left:-26px; bottom:-18px; }
  .hy-c4{ right:-40px; top:12%; }  /* Langsung praktek ngomong: naik */
  .hy-c5{ left:-34px; top:76%; }   /* Full Mandarin di kelas: turun, dekat 1k++ */

  /* strip */
  .hy-strip{ background:var(--sun); color:var(--deep); padding:34px 0; }
  .hy-strip .hy-wrap{ display:grid; grid-template-columns:repeat(4,1fr); gap:24px; }
  .hy-it{ display:flex; gap:14px; align-items:flex-start; }
  .hy-ico{ flex:none; width:46px; height:46px; border-radius:14px; display:grid; place-items:center; font-size:22px; border:2px solid var(--deep); }
  .hy-it:nth-child(1) .hy-ico,
  .hy-it:nth-child(4) .hy-ico{ background:var(--cream); }
  .hy-it b{ display:block; font:800 17px 'Bricolage Grotesque',sans-serif; }
  .hy-it p{ margin:0; font-size:14px; color:var(--deep); }
 
  /* ---------- Umum section ---------- */
  .hy-s{ padding:88px 0; }
  .hy-light{ background:var(--cream); color:var(--deep); }
  .hy-lavs{ background:var(--soft); color:var(--deep); }
  #program{ --ac:var(--sun); }
  #ourservice{ --ac:var(--cream); background:var(--sun); }
  #reward{ --ac:var(--ink); }
  #event{ --ac:var(--ink); }
  #testimoni{ --ac:var(--yellow); background:var(--ink); }
  #tentang{ --ac:var(--ink); }
  .hy-head{ text-align:center; max-width:620px; margin:0 auto 48px; }
  .hy-pill{ display:inline-block; font-weight:800; font-size:13px; padding:5px 14px; border-radius:999px; background:var(--ac,var(--sun)); color:var(--deep); margin-bottom:14px; }
  .hy-head h2{ font-size:clamp(30px,4vw,48px); line-height:1.1; letter-spacing:-.02em; margin:0; }
  .hy-head p{ margin:14px 0 0; font-size:17px; opacity:.85; }
  .hy-white{ color:var(--deep); }
 
  .hy-prog > div:nth-child(1), .hy-umur-card:nth-child(1){ --c:var(--sun); }
  .hy-prog > div:nth-child(2), .hy-umur-card:nth-child(2){ --c:var(--mint); }
  .hy-prog > div:nth-child(3), .hy-umur-card:nth-child(3){ --c:var(--pink); }
  .hy-prog > div:nth-child(4), .hy-umur-card:nth-child(4){ --c:var(--sky); }
  .hy-prog > div:nth-child(5){ --c:var(--tan); }
  .hy-rw figure:nth-child(odd){ --c:var(--yellow); }
  .hy-rw figure:nth-child(even){ --c:var(--ink); }
 
  .hy-prog{ display:grid; grid-template-columns:repeat(6,1fr); gap:18px; }
  .hy-prog > div{ grid-column:span 2; background:color-mix(in srgb,var(--c,var(--sun)) 38%,#FFFAF2); color:var(--deep); border-radius:24px; padding:26px; font-weight:600; }
  .hy-prog > div:nth-child(4){ grid-column:2/4; } .hy-prog > div:nth-child(5){ grid-column:4/6; }
  .hy-prog b{ display:grid; place-items:center; width:42px; height:42px; border-radius:50%; background:var(--deep); color:var(--c,var(--sun)); font:800 17px 'Bricolage Grotesque',sans-serif; margin-bottom:14px; }
  .hy-prog p{ margin:0; }

    /* ===== Masalah vs Solusi (Program Kursus) ===== */
  .hy-ps{ display:grid; grid-template-columns:1fr 1fr; gap:28px; align-items:stretch; }
  .hy-ps-col{ border-radius:32px; padding:34px 30px; display:flex; flex-direction:column; }
  .hy-ps-q{ background:var(--cream); border:2px solid var(--deep); box-shadow:0 8px 0 var(--ink); }
  .hy-ps-a{ background:var(--cream); border:2px solid var(--deep); box-shadow:0 8px 0 var(--ink); }
  .hy-ps-col h3{ font-size:clamp(22px,2.6vw,30px); line-height:1.2; letter-spacing:-.01em; margin:0 0 22px; }
  .hy-ps-col .hy-pill{ align-self:flex-start; }

    /* daftar masalah (kiri) — warna pastel sama seperti kotak solusi */
  .hy-ps-list{ list-style:none; margin:0; padding:0; display:grid; gap:12px; }
  .hy-ps-list li{ display:flex; gap:14px; align-items:center; background:color-mix(in srgb,var(--c,var(--sun)) 38%,#FFFAF2); border-radius:20px; padding:14px 18px; font-weight:700; font-size:15.5px; transition:transform .2s; }
  .hy-ps-list li:hover{ transform:translateX(6px); }
  .hy-ps-list li:nth-child(1){ --c:var(--sun); }
  .hy-ps-list li:nth-child(2){ --c:var(--mint); }
  .hy-ps-list li:nth-child(3){ --c:var(--pink); }
  .hy-ps-list li:nth-child(4){ --c:var(--sky); }
  .hy-ps-list li:nth-child(5){ --c:var(--tan); }
  .hy-ps-list li span{ flex:none; display:grid; place-items:center; width:38px; height:38px; border-radius:50%; background:var(--deep); color:var(--c,var(--sun)); font:800 17px 'Bricolage Grotesque',sans-serif; }

  /* quote — teks hijau saja, tanpa kotak */
  .hy-ps-quote{ margin:28px 0 0; padding:0; background:none; color:var(--deep); font:800 clamp(19px,2.2vw,26px)/1.3 'Bricolage Grotesque',sans-serif; text-align:center; }
  
  /* 5 poin kelas Haoyou (kanan) — pakai warna pastel yang sama */
  .hy-ps-steps{ display:grid; gap:12px; }
  .hy-ps-steps > div{ display:flex; gap:14px; align-items:center; background:color-mix(in srgb,var(--c,var(--sun)) 38%,#FFFAF2); border-radius:20px; padding:14px 18px; font-weight:700; font-size:15.5px; transition:transform .2s; }
  .hy-ps-steps > div:hover{ transform:translateX(-6px); }
  .hy-ps-steps > div:nth-child(1){ --c:var(--sun); }
  .hy-ps-steps > div:nth-child(2){ --c:var(--mint); }
  .hy-ps-steps > div:nth-child(3){ --c:var(--pink); }
  .hy-ps-steps > div:nth-child(4){ --c:var(--sky); }
  .hy-ps-steps > div:nth-child(5){ --c:var(--tan); }
  .hy-ps-steps b{ flex:none; display:grid; place-items:center; width:38px; height:38px; border-radius:50%; background:var(--deep); color:var(--c,var(--sun)); font:800 16px 'Bricolage Grotesque',sans-serif; }
  .hy-ps-steps p{ margin:0; }

  @media(max-width:900px){
    .hy-ps{ grid-template-columns:1fr; }
    .hy-ps-col{ padding:26px 20px; }
  }

  .hy-kelas{ margin-top:56px; background:var(--sun); color:var(--deep); border-radius:36px; padding:52px 28px; text-align:center; }
  .hy-kelas .hy-pill{ background:var(--deep); color:var(--sun); }
  .hy-kelas h3{ font-size:34px; margin:0 0 26px; }
  .hy-chips{ display:flex; flex-wrap:wrap; gap:12px; justify-content:center; max-width:760px; margin:0 auto; }
  
  /* ===== Pilihan Kelas (tombol) ===== */
  .hy-chips button{ font:800 16px 'Nunito',sans-serif; color:var(--deep); background:var(--cream); padding:12px 22px; border-radius:999px; border:2px solid var(--deep); cursor:pointer; box-shadow:0 4px 0 var(--ink); transition:transform .15s, box-shadow .15s; }
  .hy-chips button:nth-child(3n+1){ box-shadow:0 4px 0 var(--mint); }
  .hy-chips button:nth-child(3n+2){ box-shadow:0 4px 0 var(--pink); }
  .hy-chips button:nth-child(3n){ box-shadow:0 4px 0 var(--sky); }
  .hy-chips button:hover{ transform:translateY(-3px); background:#fff; }
  .hy-kelas-hint{ margin:22px 0 0; font-size:13px; font-weight:800; opacity:.7; }

  /* ===== Popup detail kelas ===== */
  .hy-kmodal{ position:fixed; inset:0; background:rgba(47,75,59,.8); display:none; z-index:80; padding:20px; overflow-y:auto; }
  .hy-kmodal.on{ display:block; }
  .hy-kbox{ max-width:940px; margin:20px auto; background:var(--cream); border:2px solid var(--deep); border-radius:30px; overflow:hidden; box-shadow:0 12px 0 var(--ink); }
  .hy-khead{ position:sticky; top:0; z-index:5; display:flex; align-items:center; justify-content:space-between; gap:16px; background:var(--yellow); border-bottom:2px solid var(--deep); padding:16px 26px; }
  .hy-khead h3{ margin:0; font:800 clamp(22px,3.4vw,36px)/1.1 'Bricolage Grotesque',sans-serif; color:var(--deep); }
  .hy-khead .hy-btn{ background:var(--cream); color:var(--deep); padding:9px 22px; font-size:14px; flex:none; }
  .hy-kbody{ padding:30px 26px 36px; }

  .hy-kd[hidden]{ display:none; }
  .hy-kd p{ margin:0 0 10px; }
  .hy-kd-top{ display:grid; grid-template-columns:1.4fr .6fr; gap:26px; align-items:start; margin-bottom:30px; }
  .hy-kd-top:not(:has(.hy-kd-media)){ grid-template-columns:1fr; }
  .hy-kd-intro{ background:var(--sun); border:2px solid var(--deep); border-radius:24px; padding:24px 26px; font-size:16.5px; line-height:1.75; box-shadow:0 6px 0 var(--ink); }
  .hy-kd-intro b, .hy-kd-sec b{ background:var(--yellow); padding:0 6px; border-radius:6px; }
  .hy-kd-media{ width:100%; border-radius:24px; border:3px solid var(--deep); box-shadow:8px 8px 0 var(--ink); object-fit:cover; max-height:420px; background:#000; display:block; }
  video.hy-kd-media{ aspect-ratio:9/16; }

  .hy-kd-sec{ margin-bottom:22px; border:2px solid var(--deep); border-radius:22px; overflow:hidden; background:#fff; }
  .hy-kd-bar{ margin:0; background:var(--yellow); border-bottom:2px solid var(--deep); padding:11px 22px; font:800 18px 'Bricolage Grotesque',sans-serif; color:var(--deep); }
  .hy-kd-in{ padding:20px 22px; display:grid; gap:22px; align-items:start; font-size:15.5px; line-height:1.7; }
  .hy-kd-in.has-img{ grid-template-columns:1fr 220px; }
  .hy-kd-in img{ width:100%; border-radius:18px; border:2px solid var(--deep); object-fit:cover; }
  .hy-kd-in ul{ margin:6px 0 12px; padding:0; list-style:none; display:grid; gap:7px; }
  .hy-kd-in li{ position:relative; padding-left:28px; font-weight:700; }
  .hy-kd-in li::before{ content:"✓"; position:absolute; left:0; top:1px; width:20px; height:20px; border-radius:50%; background:var(--deep); color:var(--yellow); font-size:12px; display:grid; place-items:center; }
  .hy-kd-note{ background:var(--sun); border-left:6px solid var(--yellow); border-radius:12px; padding:12px 16px; font-weight:700; }

  .hy-kd-cards{ display:grid; grid-template-columns:1fr 1fr; gap:14px; }
  .hy-kd-cards.c1{ grid-template-columns:1fr; }
  .hy-kd-card{ background:color-mix(in srgb,var(--c,var(--sun)) 38%,#FFFAF2); border-radius:18px; padding:16px 18px; }
  .hy-kd-card:nth-child(1){ --c:var(--sun); } .hy-kd-card:nth-child(2){ --c:var(--mint); }
  .hy-kd-card:nth-child(3){ --c:var(--pink); } .hy-kd-card:nth-child(4){ --c:var(--sky); }
  .hy-kd-card:nth-child(5){ --c:var(--tan); } .hy-kd-card:nth-child(6){ --c:var(--lav); }
  .hy-kd-card .t{ display:block; font:800 20px 'Bricolage Grotesque',sans-serif; margin-bottom:4px; background:none; padding:0; }
  .hy-kd-card p{ margin:0; font-size:14.5px; }

  @media(max-width:760px){
    .hy-kd-top, .hy-kd-in.has-img, .hy-kd-cards{ grid-template-columns:1fr; }
    .hy-kd-media{ max-height:320px; }
    video.hy-kd-media{ max-width:260px; margin:0 auto; }
    .hy-kbody{ padding:22px 16px 28px; }
    .hy-khead{ padding:12px 16px; }
  }

  .hy-umur{ display:grid; grid-template-columns:repeat(4,1fr); gap:22px; }
  .hy-umur-card{ text-align:center; }
  .hy-umur-card .ph{ aspect-ratio:1; border-radius:28px; background:var(--lav); overflow:hidden; border:4px solid var(--deep); box-shadow:0 8px 0 var(--c,var(--sun)); transition:transform .2s; }
  .hy-umur-card:hover .ph{ transform:translateY(-6px) rotate(-1.5deg); }
  .hy-umur-card .ph img{ width:100%; height:100%; object-fit:cover; display:block; }
  .hy-umur-card h3{ font-size:19px; margin:18px 0 0; }
  .hy-umur-card p{ margin:0; font-size:14px; opacity:.75; }
 
  /* Service */
  .hy-svc{ max-width:760px; margin:0 auto; display:grid; gap:14px; }
  .hy-svc > div{ display:flex; align-items:center; gap:18px; background:var(--cream); border-radius:22px; padding:16px 22px; font:800 19px 'Bricolage Grotesque',sans-serif; color:var(--deep); transition:transform .2s; }
  .hy-svc > div:hover{ transform:translateX(6px); }
  .hy-svc span{ flex:none; width:52px; height:52px; border-radius:50%; background:var(--yellow); border:2px solid var(--deep); display:grid; place-items:center; font-size:24px; }
  /* Layanan Kami: poin di kiri, video di kanan */
  .hy-svc-wrap{ display:grid; grid-template-columns:minmax(0,760px) 300px; gap:40px; justify-content:center; align-items:center; }
  .hy-svc-wrap .hy-svc{ width:100%; margin:0; }
  .hy-svc-vid{ display:block; width:100%; height:auto; background:#000; border-radius:32px; border:5px solid var(--cream); box-shadow:12px 12px 0 var(--ink); }

  @media(max-width:900px){
    .hy-svc-wrap{ grid-template-columns:minmax(0,760px); }
    .hy-svc-vid{ max-width:280px; justify-self:center; }
  }
  /* Reward */
  .hy-flow{ display:flex; justify-content:center; align-items:center; gap:18px; margin-bottom:48px; flex-wrap:wrap; }
  .hy-flow > div{ text-align:center; font-weight:800; }
  .hy-flow span{ display:grid; place-items:center; width:68px; height:68px; border-radius:50%; background:var(--yellow); border:2px solid var(--deep); font-size:28px; margin:0 auto 6px; }
  .hy-flow i{ font:800 26px 'Bricolage Grotesque'; font-style:normal; color:var(--deep); }
  .hy-rw{ display:grid; grid-template-columns:repeat(5,1fr); gap:16px; }
  .hy-rw figure{ margin:0; background:var(--cream); border-radius:24px; padding:14px 14px 18px; text-align:center; box-shadow:0 8px 0 var(--c,var(--yellow)); border:2px solid var(--deep); transition:transform .2s; }
  .hy-rw figure:hover{ transform:translateY(-6px); }
  .hy-rw img{ width:100%; aspect-ratio:1; object-fit:contain; border-radius:14px; display:block; }
  .hy-rw figcaption{ margin-top:10px; font:800 14px/1.3 'Nunito',sans-serif; color:var(--deep); }
 
  /* Event */
.hy-ev{ display:grid; grid-template-columns:1.3fr .7fr; gap:56px; align-items:center; }
.hy-ev-text{ display:grid; gap:20px; }
.hy-ev p{ margin:0; font-size:17px; line-height:1.75; }
.hy-ev strong{ font-weight:800; }

/* kotak intro */
.hy-ev-intro{ background:var(--cream); border:2px solid var(--deep); border-radius:28px; padding:26px 30px; box-shadow:0 7px 0 var(--yellow); }

/* highlight hijau tua */
.hy-hl{ background:var(--deep); color:var(--yellow); font-weight:800; padding:2px 10px; border-radius:8px; -webkit-box-decoration-break:clone; box-decoration-break:clone; }

/* pill "Event edukasi interaktif" */
.hy-ev h3{ justify-self:start; display:inline-flex; gap:10px; align-items:center; background:var(--deep); color:var(--yellow); padding:9px 20px; border-radius:999px; font-size:17px; margin:0; }

/* video (portrait), geser ke kanan */
.hy-video-wrap{ justify-self:end; width:100%; max-width:320px; }
.hy-vid{ display:block; width:100%; aspect-ratio:9/16; object-fit:cover; background:#000; border-radius:32px; border:5px solid var(--cream); box-shadow:12px 12px 0 var(--ink); }

/* band paragraf penuh lebar */
.hy-band{ margin-top:56px; background:var(--cream); border-radius:32px; border-left:10px solid var(--yellow); padding:34px 40px; box-shadow:0 7px 0 var(--ink); }
.hy-band p{ font-size:18px; line-height:1.8; margin:0; }
.hy-band .hy-hl{ background:var(--yellow); color:var(--deep); }

/* penutup */
.hy-closing{ max-width:780px; margin:48px auto 0; display:grid; gap:16px; text-align:center; }
.hy-closing p{ font-size:17px; line-height:1.8; margin:0; }

  /* Testimoni */
  .hy-stars{ color:var(--deep); font-size:26px; letter-spacing:4px; margin-top:8px; }
  .hy-swipe{ text-align:center; color:var(--deep); font-weight:800; font-size:13px; margin:6px 0 0; }
  .hy-lb{ position:fixed; inset:0; background:rgba(47,75,59,.92); display:none; place-items:center; z-index:60; padding:20px; cursor:zoom-out; }
  .hy-lb.on{ display:grid; } .hy-lb img{ max-width:min(92vw,460px); max-height:88vh; border-radius:18px; }

  /* Carousel testimoni (coverflow otomatis) */
  .hy-car{ position:relative; }
  .hy-stage{ position:relative; height:540px; touch-action:pan-y; user-select:none; -webkit-user-select:none; cursor:grab; overflow:hidden; }
  .hy-stage.drag{ cursor:grabbing; }
  .hy-slide{ position:absolute; left:50%; top:50%; width:300px; aspect-ratio:4/5; border-radius:26px; background:#fff; border:3px solid var(--deep); box-shadow:0 18px 40px rgba(47,75,59,.22); overflow:hidden; transition:transform .7s cubic-bezier(.22,.8,.3,1), opacity .6s, filter .6s; will-change:transform; }
  .hy-stage.drag .hy-slide{ transition:none; }
  .hy-slide img{ width:100%; height:100%; object-fit:contain; background:#fff; padding:8px; display:block; pointer-events:none; -webkit-user-drag:none; }
  .hy-nav2{ display:flex; align-items:center; justify-content:center; gap:16px; margin-top:18px; }
  .hy-arrow{ width:48px; height:48px; border-radius:50%; border:2px solid var(--deep); background:var(--cream); color:var(--deep); font-size:20px; font-weight:800; cursor:pointer; box-shadow:0 4px 0 var(--deep); transition:transform .15s; }
  .hy-arrow:hover{ transform:translateY(-2px); }
  .hy-dots{ display:flex; gap:7px; flex-wrap:wrap; justify-content:center; max-width:260px; }
  .hy-dots button{ width:9px; height:9px; padding:0; border-radius:50%; border:0; background:rgba(47,75,59,.3); cursor:pointer; transition:.2s; }
  .hy-dots button.on{ background:var(--deep); width:24px; border-radius:99px; }
 
  /* Biaya Kursus (dulu: Tentang) + harga */
  .hy-about{ text-align:center; }
  .hy-price{ margin:46px auto 0; max-width:520px; background:var(--cream); color:var(--deep); border-radius:40px; padding:44px 24px; border:4px solid var(--yellow); box-shadow:0 10px 0 var(--yellow); }
  .hy-price small{ font-weight:800; }
  .hy-price .n{ font:800 clamp(56px,10vw,96px)/1.05 'Bricolage Grotesque'; letter-spacing:-.03em; }
  .hy-price .hy-btn{ background:var(--deep); color:var(--yellow); border-color:var(--deep); margin-top:20px; }
 
  /* Footer */
  .hy-footer{ background:var(--ink); color:var(--deep); padding:56px 0 28px; border-top:6px solid var(--cream); }
  .hy-footer h3{ text-align:center; font-size:22px; color:var(--deep); margin:0 0 28px; }
  .hy-ct{ display:grid; grid-template-columns:repeat(4,1fr); gap:20px; }
  .hy-ct > a, .hy-ct > div{ display:flex; gap:12px; align-items:center; background:var(--cream); border-radius:18px; padding:16px; color:var(--deep); box-shadow:0 5px 0 var(--yellow); transition:transform .2s; }
  .hy-ct > a:hover{ transform:translateY(-4px); }
  .hy-ct small{ display:block; font-size:12px; color:var(--deep); opacity:.7; letter-spacing:.08em; }
  .hy-ct b{ font-size:15px; line-height:1.3; display:block; color:var(--deep); }
  .hy-copy{ margin:32px 0 0; border-top:1px solid rgba(47,75,59,.3); padding-top:20px; text-align:center; font-size:13px; color:var(--deep); opacity:.8; }
  
  /* ---------- Modal Daftar Trial Gratis (gaya sama seperti halaman Login) ---------- */
  .hy-modal{ position:fixed; inset:0; background:rgba(47,75,59,.75); display:none; place-items:center; z-index:70; padding:20px; overflow-y:auto; }
  .hy-modal.on{ display:grid; }
  .hy-box{ position:relative; width:100%; max-width:440px; background:#fff; border:1px solid var(--deep); border-radius:28px; padding:36px 40px 30px; font-family:'Poppins',sans-serif; }
  .hy-mlogo{ display:block; width:92px; height:92px; object-fit:contain; margin:0 auto 16px; }
  .hy-box h3{ margin:0 0 8px; text-align:center; font:700 26px/1.25 'Poppins',sans-serif; color:#1F2A24; }
  .hy-box > p{ margin:0 0 24px; text-align:center; font:400 14.5px/1.55 'Poppins',sans-serif; color:#7F9487; }
  .hy-x{ position:absolute; top:14px; right:16px; width:34px; height:34px; border-radius:50%; border:1px solid #DDE3D6; background:#fff; color:var(--deep); font-size:15px; cursor:pointer; }
  .hy-field{ margin-bottom:18px; }
  .hy-field label{ display:block; margin-bottom:8px; font:600 14px 'Poppins',sans-serif; color:var(--deep); }
  .hy-field input{ width:100%; padding:15px 18px; border:1px solid #DDE3D6; border-radius:16px; background:#EEF3EC; color:#1F2A24; font:400 16px 'Poppins',sans-serif; }
  .hy-field input::placeholder{ color:#9DAFA2; }
  .hy-field input:focus{ outline:2px solid #B3C2A0; outline-offset:1px; background:#fff; }
  .hy-err{ color:#B3261E; font:500 13px 'Poppins',sans-serif; margin-top:5px; }
  .hy-box .hy-btn{ width:100%; margin-top:6px; padding:17px 20px; text-align:center; background:#B3C2A0; color:var(--deep); border:0; border-radius:999px; font:600 16px 'Poppins',sans-serif; box-shadow:0 4px 0 #8FA07C; }
  .hy-note{ margin:16px 0 0; text-align:center; font:400 12px/1.5 'Poppins',sans-serif; color:#7F9487; }
  .hy-alt{ margin:18px 0 0; text-align:center; font:400 14px 'Poppins',sans-serif; color:#7F9487; }
  .hy-alt a{ color:var(--deep); font-weight:600; background:linear-gradient(var(--yellow),var(--yellow)) 0 100%/100% 3px no-repeat; padding-bottom:2px; }
  @media(max-width:600px){ .hy-box{ padding:30px 22px 24px; } }
  
  /* ---------- Responsive ---------- */
  @media(max-width:1000px){
    .hy-ct{ grid-template-columns:repeat(2,1fr); }
    .hy-rw{ grid-template-columns:repeat(3,1fr); }
    .hy-strip .hy-wrap{ grid-template-columns:repeat(2,1fr); }
  }
  @media(max-width:900px){
    .hy-burger{ display:block; margin-left:auto; }
    .hy-actions .hy-btn.line{ display:none; }
    .hy-actions{ margin-left:0; }
    .hy-links{ display:none; position:absolute; top:100%; left:-24px; right:-24px; flex-direction:column; gap:0; background:var(--lav); padding:8px 24px 20px; border-top:1px solid #6E9A80; box-shadow:0 20px 30px rgba(47,75,59,.3); }
    .hy-links.open{ display:flex; }
    .hy-links a{ display:block; padding:12px 0; font-size:17px; }
    .hy-m-only{ display:block; }
    .hy-hero,.hy-ev{ grid-template-columns:1fr; }
    .hy-hero{ padding-top:24px; }
    .hy-pics{ order:-1; max-width:340px; }
    .hy-chip{ font-size:12.5px; padding:8px 14px; }
    .hy-c1{ left:-14px; } .hy-c2{ right:-10px; } .hy-c3{ left:-8px; bottom:-14px; }
    .hy-c4{ right:-10px; } .hy-c5{ left:-12px; }
    .hy-pics{ margin-bottom:24px; }
    .hy-strip .hy-wrap{ grid-template-columns:1fr; }
    .hy-prog{ grid-template-columns:1fr; }
    .hy-prog > div, .hy-prog > div:nth-child(4), .hy-prog > div:nth-child(5){ grid-column:auto; }
    .hy-umur{ grid-template-columns:repeat(2,1fr); }
    .hy-rw{ grid-template-columns:repeat(2,1fr); }
    .hy-video-wrap{ justify-self:center; max-width:280px; }
    .hy-band{ padding:26px 22px; border-left-width:8px; }
    .hy-s{ padding:64px 0; }
  }
  @media(max-width:600px){
    .hy-logo small{ display:none; }
    .hy-actions .hy-btn{ padding:10px 16px; font-size:14px; }
    .hy-cta .hy-btn{ flex:1; text-align:center; }
    .hy-pics::before{ inset:18px -10px -14px 18px; }
    .hy-stage{ height:430px; }
    .hy-slide{ width:230px; }
    .hy-ct{ grid-template-columns:1fr; }
    .hy-svc > div{ font-size:16px; padding:14px 16px; }
  }
  @media(prefers-reduced-motion:no-preference){
    .hy-chip{ animation:hyFl 4s ease-in-out infinite; }
    .hy-c2{ animation-delay:-2s; } .hy-c3{ animation-delay:-1s; animation-duration:5s; }
    .hy-c4{ animation-delay:-3s; } .hy-c5{ animation-delay:-1.5s; animation-duration:4.5s; }
    @keyframes hyFl{ 50%{ transform:translateY(-8px); } }
  }
  /* teks tebal (**...**) dari editor admin */
  .hy-ev b, .hy-band b, .hy-closing b{ font-weight:800; }
  .hy-ev-intro b{ background:var(--deep); color:var(--yellow); font-weight:800; padding:2px 10px; border-radius:8px; -webkit-box-decoration-break:clone; box-decoration-break:clone; }
</style>
@endpush
 
@section('content')
 
@if (session('status'))
  <div style="background:#e2ecd7;border-bottom:1px solid #a9c98f;color:#4b6b2f;font-size:14px;padding:12px 6%;text-align:center;">
    {{ session('status') }}
  </div>
@endif
 
<div class="hy">
 
{{-- ===================== HEADER ===================== --}}
<header class="hy-header">
  <div class="hy-wrap">
    <nav class="hy-nav">
      <a class="hy-logo" href="#top">
        <img src="{{ asset('assets/img/logo.png') }}" alt="Haoyou Educator">
        <span><b>Haoyou Educator</b><small>Mandarin Learning Center</small></span>
      </a>
      <ul class="hy-links" id="hyMenu">
        <li><a href="#about">Beranda</a></li>
        <li><a href="#program">Program Kursus</a></li>
        <li><a href="#ourservice">Layanan Kami</a></li>
        <li><a href="#event">Event</a></li>
        <li><a href="#testimoni">Testimoni</a></li>
        <li><a href="#tentang">Biaya Kursus</a></li>
        <li class="hy-m-only"><a href="{{ route('login') }}">Login</a></li>
      </ul>
      <div class="hy-actions">
        <a href="{{ route('login') }}" class="hy-btn line sm">Login</a>
        <a href="{{ route('pendaftaran.create') }}" class="hy-btn fill sm">Daftar Sekarang</a>
      </div>
      <button class="hy-burger" id="hyBurger" type="button" aria-label="Buka menu" aria-expanded="false">☰</button>
    </nav>
  </div>
</header>
 
@php
    $c  = $c ?? \App\Support\Landing\LandingPage::all();
    $m     = fn ($p) => ($p && file_exists(public_path($p))) ? asset($p) : null;   // null bila file tidak ada
    $vtype = fn ($u) => str_ends_with(strtolower((string) $u), '.webm') ? 'video/webm' : 'video/mp4';
    $rich  = fn ($t) => \App\Support\Landing\LandingPage::rich($t);

    $h = $c['hero']; $pg = $c['program']; $kl = $c['kelas']; $sv = $c['layanan'];
    $rw = $c['reward']; $ev = $c['event']; $ts = $c['testimoni']; $bi = $c['biaya']; $kt = $c['kontak'];

    $judulHero = e($h['title']);
    if (($h['highlight'] ?? '') !== '' && str_contains($h['title'], $h['highlight'])) {
        $judulHero = str_replace(e($h['highlight']), '<mark>' . e($h['highlight']) . '</mark>', $judulHero);
    }
    $chipPos = ['hy-c1', 'hy-c4', 'hy-c5', 'hy-c2', 'hy-c3'];
@endphp

{{-- ===================== HERO ABOUT ===================== --}}
<div class="hy-herobg" id="top">
<div class="hy-wrap">
  <section class="hy-hero" id="about">
    <div>
      <span class="hy-tag">{{ $h['tag'] }}</span>
      <h1>{!! $judulHero !!}</h1>
      <p class="hy-lead">{{ $h['lead'] }}</p>
      <p class="hy-quote">{{ $h['quote'] }}</p>
      <div class="hy-cta">
        <button type="button" class="hy-btn fill" data-trial>{{ $h['btn_trial'] }}</button>
        <a href="{{ route('konsultasi.gratis') }}" class="hy-btn line">{{ $h['btn_konsul'] }}</a>
      </div>
    </div>
    @php $heroVid = $m($h['video'] ?? null); $heroImg = $m($h['photo'] ?? null); @endphp
    <div class="hy-pics">
      @if ($heroVid)
        <video autoplay muted loop playsinline preload="metadata" @if ($heroImg) poster="{{ $heroImg }}" @endif aria-label="Video siswa belajar Mandarin">
          <source src="{{ $heroVid }}" type="{{ $vtype($heroVid) }}">
        </video>
      @elseif ($heroImg)
        <img src="{{ $heroImg }}" alt="Foto siswa belajar Mandarin">
      @endif
      @foreach (array_slice($h['chips'], 0, 5) as $i => $chip)
        <div class="hy-chip {{ $chipPos[$i] }}">
          @if (preg_match('/\p{Han}/u', $chip['icon'] ?? ''))<em>{{ $chip['icon'] }}</em>@else{{ $chip['icon'] }}&nbsp;@endif{{ $chip['text'] }}
        </div>
      @endforeach
    </div>
  </section>
</div>
</div>

{{-- Strip ringkasan --}}
<section class="hy-strip"><div class="hy-wrap">
  @foreach ($h['strip'] as $s)
    <div class="hy-it"><span class="hy-ico">{{ $s['icon'] }}</span><span><b>{{ $s['title'] }}</b><p>{{ $s['text'] }}</p></span></div>
  @endforeach
</div></section>

{{-- ===================== PROGRAM KURSUS ===================== --}}
<section class="hy-s hy-light" id="program">
  <div class="hy-wrap">
    <div class="hy-head">
      <span class="hy-pill">{{ $pg['pill'] }}</span>
      <h2>{{ $pg['title'] }}</h2>
      <p>{{ $pg['subtitle'] }}</p>
    </div>

    <div class="hy-ps">
      <div class="hy-ps-col hy-ps-q">
        <span class="hy-pill" style="background:var(--yellow);">{{ $pg['masalah_pill'] }}</span>
        <h3>{{ $pg['masalah_title'] }}</h3>
        <ul class="hy-ps-list">
          @foreach ($pg['masalah'] as $mm)
            <li><span>❓</span>{{ $mm }}</li>
          @endforeach
        </ul>
        <p class="hy-ps-quote">{{ $pg['masalah_quote'] }}</p>
      </div>

      <div class="hy-ps-col hy-ps-a">
        <span class="hy-pill" style="background:var(--yellow);">{{ $pg['solusi_pill'] }}</span>
        <h3>{{ $pg['solusi_title'] }}</h3>
        <div class="hy-ps-steps">
          @foreach ($pg['solusi'] as $i => $poin)
            <div><b>{{ $i + 1 }}</b><p>{{ $poin }}</p></div>
          @endforeach
        </div>
      </div>
    </div>

    <div class="hy-kelas">
      <span class="hy-pill">{{ $kl['pill'] }}</span>
      <h3>{{ $kl['title'] }}</h3>
      <div class="hy-chips">
        @foreach ($kl['classes'] as $ki => $kelas)
          <button type="button" data-kelas="{{ $ki }}">{{ $kelas['label'] }}</button>
        @endforeach
      </div>
      <p class="hy-kelas-hint">{{ $kl['hint'] }}</p>
    </div>

    <div class="hy-head" style="margin-top:72px;">
      <span class="hy-pill">{{ $pg['umur_pill'] }}</span>
      <h2>{{ $pg['umur_title'] }}</h2>
    </div>
    <div class="hy-umur">
      @foreach ($pg['umur'] as $k)
        <div class="hy-umur-card">
          <div class="ph">@if ($m($k['foto']))<img src="{{ $m($k['foto']) }}" alt="{{ $k['nama'] }}" loading="lazy">@endif</div>
          <h3>{{ $k['nama'] }}</h3>
          <p>({{ $k['usia'] }})</p>
        </div>
      @endforeach
    </div>
  </div>
</section>

{{-- ===================== LAYANAN KAMI ===================== --}}
<section class="hy-s" id="ourservice">
  <div class="hy-wrap">
    <div class="hy-head">
      <span class="hy-pill">{{ $sv['pill'] }}</span>
      <h2 class="hy-white">{{ $sv['title'] }}</h2>
      <p>{{ $sv['subtitle'] }}</p>
    </div>
    @php $svcVid = $m($sv['video'] ?? null); @endphp
    @if ($svcVid)
      <div class="hy-svc-wrap">
        <div class="hy-svc">
          @foreach ($sv['items'] as $it)
            <div><span>{{ $it['icon'] }}</span>{{ $it['text'] }}</div>
          @endforeach
        </div>
        <video class="hy-svc-vid" controls playsinline preload="metadata">
          <source src="{{ $svcVid }}" type="{{ $vtype($svcVid) }}">
          Browser kamu tidak mendukung video.
        </video>
      </div>
    @else
      <div class="hy-svc">
        @foreach ($sv['items'] as $it)
          <div><span>{{ $it['icon'] }}</span>{{ $it['text'] }}</div>
        @endforeach
      </div>
    @endif
  </div>
</section>

{{-- ===================== REWARD SYSTEM ===================== --}}
<section class="hy-s hy-light" id="reward">
  <div class="hy-wrap">
    <div class="hy-head">
      <span class="hy-pill">{{ $rw['pill'] }}</span>
      <h2>{{ $rw['title'] }}</h2>
      <p>{{ $rw['subtitle'] }}</p>
    </div>
    <div class="hy-flow">
      <div><span>📖</span>Belajar</div><i>→</i>
      <div><span>⭐</span>Poin</div><i>→</i>
      <div><span>🎁</span>Hadiah</div>
    </div>
    <div class="hy-rw">
      @foreach ($rw['items'] as $hadiah)
        <figure>
          @if ($m($hadiah['gambar']))<img src="{{ $m($hadiah['gambar']) }}" alt="{{ $hadiah['nama'] }}" loading="lazy">@endif
          <figcaption>{{ $hadiah['nama'] }}</figcaption>
        </figure>
      @endforeach
    </div>
  </div>
</section>

{{-- ===================== EVENT ===================== --}}
<section class="hy-s hy-lavs" id="event">
  <div class="hy-wrap">
    <div class="hy-head">
      <span class="hy-pill">{{ $ev['pill'] }}</span>
      <h2>{{ $ev['title'] }}</h2>
    </div>

    <div class="hy-ev">
      <div class="hy-ev-text">
        <div class="hy-ev-intro"><p>{{ $rich($ev['intro']) }}</p></div>
        <h3>{{ $ev['label'] }}</h3>
        <p>{{ $rich($ev['text']) }}</p>
      </div>

      @php $evVid = $m($ev['video'] ?? null); $evPoster = $m($ev['poster'] ?? null); @endphp
      @if ($evVid)
        <div class="hy-video-wrap">
          <video class="hy-vid" controls playsinline preload="metadata" @if ($evPoster) poster="{{ $evPoster }}" @endif>
            <source src="{{ $evVid }}" type="{{ $vtype($evVid) }}">
            Browser kamu tidak mendukung video.
          </video>
        </div>
      @endif
    </div>

    <div class="hy-band"><p>{{ $rich($ev['band']) }}</p></div>

    <div class="hy-closing">
      @foreach ($ev['closing'] as $line)<p>{{ $rich($line) }}</p>@endforeach
    </div>
  </div>
</section>

{{-- ===================== TESTIMONI (CAROUSEL) ===================== --}}
<section class="hy-s" id="testimoni">
  <div class="hy-wrap">
    <div class="hy-head">
      <span class="hy-pill">{{ $ts['pill'] }}</span>
      <h2 class="hy-white">{{ $ts['title'] }}</h2>
      <div class="hy-stars">★★★★★</div>
      <p>{{ $ts['subtitle'] }}</p>
    </div>

    <div class="hy-car" id="hyCar">
      <div class="hy-stage" id="hyStage">
        @foreach ($ts['photos'] as $i => $ft)
          @if ($m($ft['img']))
            <div class="hy-slide">
              <img src="{{ $m($ft['img']) }}" alt="Testimoni {{ $i + 1 }}" loading="lazy" draggable="false">
            </div>
          @endif
        @endforeach
      </div>
      <div class="hy-nav2">
        <button type="button" class="hy-arrow" id="hyPrev" aria-label="Sebelumnya">←</button>
        <div class="hy-dots" id="hyDots"></div>
        <button type="button" class="hy-arrow" id="hyNext" aria-label="Berikutnya">→</button>
      </div>
    </div>
    <p class="hy-swipe">← geser untuk melihat lainnya →</p>
  </div>
</section>

{{-- ===================== BIAYA KURSUS ===================== --}}
<section class="hy-s hy-about" id="tentang" style="padding-top:40px;">
  <div class="hy-wrap">
    <div class="hy-head" style="margin-bottom:0;">
      <span class="hy-pill">{{ $bi['pill'] }}</span>
      <h2 class="hy-white">{{ $bi['title'] }}</h2>
      <p>{{ $bi['subtitle'] }}</p>
    </div>
    <div class="hy-price">
      <small>{{ $bi['price_label'] }}</small>
      <div class="n">{{ $bi['price'] }}</div>
      <small>{{ $bi['price_unit'] }}</small><br>
      <a href="{{ route('pendaftaran.create') }}" class="hy-btn">{{ $bi['btn'] }}</a>
    </div>
  </div>
</section>

{{-- ===================== FOOTER ===================== --}}
@php
  $waNomor = preg_replace('/\D+/', '', $kt['whatsapp']) ?: ($whatsappAdmin ?? '');
  $igUser  = ltrim($kt['instagram'], '@');
  $ttUser  = ltrim($kt['tiktok'], '@');
@endphp
<footer class="hy-footer" id="kontak">
  <div class="hy-wrap">
    <h3>Hubungi Kami</h3>
    <div class="hy-ct">
      <a href="https://wa.me/{{ $waNomor }}" target="_blank" rel="noopener">
        <iconify-icon icon="logos:whatsapp-icon" width="34"></iconify-icon>
        <span><small>WHATSAPP</small><b>{{ $kt['whatsapp_display'] }}</b></span>
      </a>
      <a href="https://instagram.com/{{ $igUser }}" target="_blank" rel="noopener">
        <iconify-icon icon="skill-icons:instagram" width="34"></iconify-icon>
        <span><small>INSTAGRAM</small><b>{{ '@' . $igUser }}</b></span>
      </a>
      <a href="https://tiktok.com/{{ '@' . $ttUser }}" target="_blank" rel="noopener">
        <iconify-icon icon="logos:tiktok-icon" width="34"></iconify-icon>
        <span><small>TIKTOK</small><b>{{ '@' . $ttUser }}</b></span>
      </a>
      <div>
        <span style="font-size:30px;line-height:1;">📍</span>
        <span><small>ALAMAT</small><b>{!! nl2br(e($kt['address'])) !!}</b></span>
      </div>
    </div>
    <p class="hy-copy">{{ $kt['copyright'] }}</p>
  </div>
</footer>

{{-- ===================== POPUP DETAIL KELAS ===================== --}}
<div class="hy-kmodal" id="hyKelasModal" role="dialog" aria-modal="true" aria-labelledby="hyKelasTitle">
  <div class="hy-kbox">
    <div class="hy-khead">
      <h3 id="hyKelasTitle">Detail Kelas</h3>
      <button type="button" class="hy-btn" id="hyKelasClose">← Back</button>
    </div>
    <div class="hy-kbody">
      @foreach ($kl['classes'] as $ki => $d)
        @php $vid = $m($d['video'] ?? null); $img = $vid ? null : $m($d['img'] ?? null); @endphp
        <div class="hy-kd" data-k="{{ $ki }}" data-judul="{{ $d['judul'] }}" hidden>

          <div class="hy-kd-top">
            <div class="hy-kd-intro">{{ $rich($d['intro'] ?? '') }}</div>
            @if ($vid)
              <video class="hy-kd-media" controls playsinline preload="none"><source src="{{ $vid }}" type="{{ $vtype($vid) }}"></video>
            @elseif ($img)
              <img class="hy-kd-media" src="{{ $img }}" alt="{{ $d['judul'] }}" loading="lazy">
            @endif
          </div>

          @foreach ($d['sections'] ?? [] as $s)
            @php $simg = $m($s['img'] ?? null); @endphp
            <div class="hy-kd-sec">
              <h4 class="hy-kd-bar">✓ {{ $s['title'] }}</h4>
              <div class="hy-kd-in {{ $simg ? 'has-img' : '' }}">
                <div>
                  @if (! empty($s['text']))<p>{{ $rich($s['text']) }}</p>@endif
                  @if (! empty($s['list']))
                    <ul>@foreach ($s['list'] as $li)<li>{{ $rich($li) }}</li>@endforeach</ul>
                  @endif
                  @if (! empty($s['text2']))<p>{{ $rich($s['text2']) }}</p>@endif
                  @if (! empty($s['cards']))
                    <div class="hy-kd-cards {{ ! empty($s['cols1']) ? 'c1' : '' }}">
                      @foreach ($s['cards'] as $cd)
                        <div class="hy-kd-card"><b class="t">{{ $cd['t'] }}</b><p>{{ $rich($cd['p']) }}</p></div>
                      @endforeach
                    </div>
                  @endif
                  @if (! empty($s['note']))<div class="hy-kd-note">{{ $rich($s['note']) }}</div>@endif
                </div>
                @if ($simg)<img src="{{ $simg }}" alt="{{ $s['title'] }}" loading="lazy">@endif
              </div>
            </div>
          @endforeach

        </div>
      @endforeach
    </div>
  </div>
</div>

{{-- Lightbox testimoni --}}
<div class="hy-lb" id="hyLb"><img alt=""></div>

{{-- Modal: Daftar Trial Gratis (Nama + No. WhatsApp saja) --}}
<div class="hy-modal {{ $errors->any() ? 'on' : '' }}" id="hyTrial" role="dialog" aria-modal="true" aria-labelledby="hyTrialTitle">
  <div class="hy-box">
    <button type="button" class="hy-x" id="hyTrialClose" aria-label="Tutup">✕</button>
    <h3 id="hyTrialTitle">Daftar Trial Gratis</h3>
    <p>Isi nama dan nomor WhatsApp kamu, admin kami akan segera menghubungi.</p>
    <form method="POST" action="{{ route('trial.gratis') }}">
      @csrf
      <div class="hy-field">
        <label for="trNama">Nama</label>
        <input type="text" id="trNama" name="nama" value="{{ old('nama') }}" placeholder="Nama lengkap" required maxlength="100" autocomplete="name">
        @error('nama')<div class="hy-err">{{ $message }}</div>@enderror
      </div>
      <div class="hy-field">
        <label for="trWa">Nomor WhatsApp</label>
        <input type="tel" id="trWa" name="whatsapp" value="{{ old('whatsapp') }}" placeholder="0812xxxxxxxx" required inputmode="tel" autocomplete="tel">
        @error('whatsapp')<div class="hy-err">{{ $message }}</div>@enderror
      </div>
      <button type="submit" class="hy-btn fill">Kirim &amp; Chat Admin</button>
    </form>
    <p class="hy-note">Admin membalas pada jam operasional. Data kamu tidak dibagikan kepada pihak lain.</p>
  </div>
</div>
 
</div>{{-- /.hy --}}
 
<script src="https://code.iconify.design/iconify-icon/2.1.0/iconify-icon.min.js"></script>
<script>
  // Menu mobile
  const burger = document.getElementById('hyBurger'), menu = document.getElementById('hyMenu');
  burger.addEventListener('click', () => {
    const open = menu.classList.toggle('open');
    burger.setAttribute('aria-expanded', open);
    burger.textContent = open ? '✕' : '☰';
  });
  menu.querySelectorAll('a').forEach(a => a.addEventListener('click', () => {
    menu.classList.remove('open'); burger.textContent = '☰'; burger.setAttribute('aria-expanded', false);
  }));
 
  // Lightbox testimoni (dipakai oleh carousel di bawah)
  const lb = document.getElementById('hyLb');
  lb.addEventListener('click', () => lb.classList.remove('on'));

  // Carousel testimoni (coverflow otomatis)
  (() => {
    const stage = document.getElementById('hyStage');
    const slides = [...stage.querySelectorAll('.hy-slide')];
    const dotsBox = document.getElementById('hyDots');
    const n = slides.length;
    if (!n) return;
    const AUTO_MS = 2800;                       // jeda antar slide otomatis (ms)
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let cur = 0, timer = null;

    const dots = slides.map((_, i) => {
      const d = document.createElement('button');
      d.type = 'button'; d.setAttribute('aria-label', 'Foto ' + (i + 1));
      d.addEventListener('click', () => { go(i); restart(); });
      dotsBox.appendChild(d); return d;
    });

    function render(dragPx = 0) {
      const mobile = stage.clientWidth < 600;
      const W = slides[0].offsetWidth;
      const first = mobile ? .64 : .70;         // jarak kartu samping pertama (x lebar kartu)
      const next  = mobile ? .22 : .26;         // tambahan jarak untuk kartu yang lebih jauh
      slides.forEach((s, i) => {
        let d = i - cur;
        if (d > n / 2) d -= n; if (d < -n / 2) d += n;   // loop melingkar
        const a = Math.abs(d), sign = d < 0 ? -1 : 1;
        const x = (a === 0 ? 0 : sign * (first + (a - 1) * next) * W) + dragPx * .6;
        const y = a === 0 ? -8 : 16 + (a - 1) * 8;
        const sc = a === 0 ? 1 : Math.max(.88 - (a - 1) * .08, .6);
        s.style.transform = `translate(-50%,-50%) translate(${x}px,${y}px) scale(${sc})`;
        s.style.zIndex = 20 - a;
        s.style.opacity = a === 0 ? 1 : a === 1 ? .92 : a === 2 ? .55 : 0;
        s.style.filter = a === 0 ? 'none' : `blur(${a * .6}px) brightness(.97)`;
        s.style.pointerEvents = a > 2 ? 'none' : 'auto';
        s.classList.toggle('is-c', d === 0);
      });
      dots.forEach((d, i) => d.classList.toggle('on', i === cur));
    }
    function go(i) { cur = (i + n) % n; render(); }

    // Putar otomatis
    function stop() { clearInterval(timer); timer = null; }
    function start() { if (reduce || timer) return; timer = setInterval(() => go(cur + 1), AUTO_MS); }
    function restart() { stop(); start(); }

    document.getElementById('hyPrev').addEventListener('click', () => { go(cur - 1); restart(); });
    document.getElementById('hyNext').addEventListener('click', () => { go(cur + 1); restart(); });

    // Berhenti saat di-hover / fokus, lanjut saat dilepas
    stage.addEventListener('mouseenter', stop);
    stage.addEventListener('mouseleave', start);
    document.addEventListener('visibilitychange', () => document.hidden ? stop() : start());

    // Drag / swipe
    let startX = 0, dx = 0, down = false, moved = false;
    stage.addEventListener('pointerdown', e => {
      down = true; moved = false; startX = e.clientX; dx = 0; stop();
    });
    window.addEventListener('pointermove', e => {
      if (!down) return;
      dx = e.clientX - startX;
      if (Math.abs(dx) > 6) { moved = true; stage.classList.add('drag'); }
      if (moved) render(dx);
    });
    window.addEventListener('pointerup', e => {
      if (!down) return;
      down = false; stage.classList.remove('drag');
      if (moved) {
        if (dx < -50) go(cur + 1); else if (dx > 50) go(cur - 1); else render();
        setTimeout(start, 1500);
      } else {
        // klik: kartu tengah = zoom (autoplay berhenti), kartu samping = pindah ke kartu itu
        const s = e.target.closest && e.target.closest('.hy-slide');
        if (s) {
          const i = slides.indexOf(s);
          if (i === cur) { lb.firstElementChild.src = s.querySelector('img').src; lb.classList.add('on'); }
          else { go(i); setTimeout(start, 1500); }
        }
      }
    });
    // Lanjut autoplay setelah lightbox ditutup
    lb.addEventListener('click', () => setTimeout(start, 800));

    // Keyboard + resize
    stage.setAttribute('tabindex', '0');
    stage.addEventListener('keydown', e => {
      if (e.key === 'ArrowLeft') { go(cur - 1); restart(); }
      if (e.key === 'ArrowRight') { go(cur + 1); restart(); }
    });
    window.addEventListener('resize', () => render());
    render(); start();
  })();

  // Modal Daftar Trial Gratis
  const trial = document.getElementById('hyTrial');
  const openTrial = () => { trial.classList.add('on'); setTimeout(() => document.getElementById('trNama').focus(), 50); };
  const closeTrial = () => trial.classList.remove('on');
  document.querySelectorAll('[data-trial]').forEach(b => b.addEventListener('click', openTrial));
  document.getElementById('hyTrialClose').addEventListener('click', closeTrial);
  trial.addEventListener('click', e => { if (e.target === trial) closeTrial(); });

  // Popup detail kelas
  const kModal = document.getElementById('hyKelasModal');
  const kTitle = document.getElementById('hyKelasTitle');
  function openKelas(k) {
    kModal.querySelectorAll('.hy-kd').forEach(el => {
      el.hidden = el.dataset.k !== k;
      if (!el.hidden) kTitle.textContent = el.dataset.judul;
    });
    kModal.classList.add('on');
    kModal.scrollTop = 0;
    document.body.style.overflow = 'hidden';
  }
  function closeKelas() {
    kModal.classList.remove('on');
    kModal.querySelectorAll('video').forEach(v => v.pause());
    document.body.style.overflow = '';
  }
  document.querySelectorAll('[data-kelas]').forEach(b => b.addEventListener('click', () => openKelas(b.dataset.kelas)));
  document.getElementById('hyKelasClose').addEventListener('click', closeKelas);
  kModal.addEventListener('click', e => { if (e.target === kModal) closeKelas(); });

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { lb.classList.remove('on'); closeTrial(); closeKelas(); }
  });
</script>
 
@endsection