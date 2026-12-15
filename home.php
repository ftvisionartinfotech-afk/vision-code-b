<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Vision Code-B - All in one Dashboard For your website</title>
    <meta name="description" content="Plan, publish, reply and report across social networks from one animated command center. Orbitly replaces your tool sprawl."/>
     <link rel="shortcut icon" type="image/x-icon" href="assets/favicon.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Caacupe+One&display=swap" rel="stylesheet"/>
    <style>
      /* ============ Design tokens — white + aqua ============ */
      :root {
        --radius: 1rem;
        --bg: #ffffff;
        --ink: #eafcfe; /* pale aqua section wash, replaces the old near-black "ink" */
        --panel: #f3fdfe; /* card / glass surface */
        --panel-strong: #e3f8fb;
        --foreground: #07262c; /* near-black teal ink for text */
        --muted: #2f4b4b;
        --border: rgba(6, 162, 149, 0.16);
        --border-strong: rgba(6, 162, 162, 0.3);
        --input-border: rgba(6, 148, 162, 0.35);

        --aqua: #80d6d649;
        --aqua-deep: #3fa19d;
        --aqua-light: #c7ece6;
        --aqua-ink: #023238; /* text color sitting on top of the aqua gradient */

        --gradient-glow: linear-gradient(
          135deg,
          var(--aqua),
          var(--aqua-light)
        );
        --gradient-veil: radial-gradient(
          120% 90% at 50% 0%,
          rgba(6, 182, 212, 0.16),
          transparent 70%
        );
        --shadow-float: 0 40px 120px -40px rgba(6, 182, 212, 0.45);
        --shadow-panel: 0 30px 80px -30px rgba(7, 38, 44, 0.16);

        --font-display: "Space Grotesk", ui-sans-serif, system-ui, sans-serif;
        --font-sans: "DM Sans", ui-sans-serif, system-ui, sans-serif;
      }

      * {
        box-sizing: border-box;
      }
      html {
        scroll-behavior: smooth;
      }
      body {
        margin: 0;
        background: var(--bg);
        color: var(--foreground);
        font-family: var(--font-sans);
        -webkit-font-smoothing: antialiased;
        overflow-x: clip;
      }
      h1,
      h2,
      h3,
      h4 {
        font-family: var(--font-display);
        letter-spacing: -0.03em;
        margin: 0;
      }
      p {
        margin: 0;
      }
      a {
        color: inherit;
        text-decoration: none;
      }
      ul {
        list-style: none;
        margin: 0;
        padding: 0;
      }
      img {
        display: block;
        max-width: 100%;
      }
      button {
        font-family: inherit;
        cursor: pointer;
        background: none;
        border: none;
        color: inherit;
      }

      .text-gradient {
        background-image: var(--aqua-ink);
        -webkit-background-clip: text;
        background-clip: text;
        /* color: transparent; */
      }
      .veil {
        background-image: var(--gradient-veil);
      }
      .glass {
        background-color: rgba(243, 253, 254, 0.72);
        backdrop-filter: blur(18px);
        -webkit-backdrop-filter: blur(18px);
        border: 1px solid var(--border);
      }
      .grid-lines {
        background-image:
          linear-gradient(rgba(6, 150, 164, 0.07) 1px, transparent 1px),
          linear-gradient(90deg, rgba(6, 150, 164, 0.07) 1px, transparent 1px);
        background-size: 64px 64px;
      }
      .scene {
        perspective: 1600px;
      }
      .preserve-3d {
        transform-style: preserve-3d;
      }
      .max-w-7xl {
        max-width: 80rem;
        margin-inline: auto;
      }
      .px-6 {
        padding-inline: 1.5rem;
      }
      .uppercase {
        text-transform: uppercase;
      }

      /* Keyframes */
      @keyframes float-slow {
        0%,
        100% {
          transform: translate3d(0, 0, 0) rotate(0deg);
        }
        50% {
          transform: translate3d(0, -22px, 0) rotate(6deg);
        }
      }
      @keyframes spin-y {
        from {
          transform: rotateY(0deg);
        }
        to {
          transform: rotateY(360deg);
        }
      }
      @keyframes marquee-x {
        from {
          transform: translateX(0);
        }
        to {
          transform: translateX(-50%);
        }
      }
      @keyframes pulse-ring {
        0% {
          opacity: 0.6;
          transform: scale(0.8);
        }
        100% {
          opacity: 0;
          transform: scale(1.6);
        }
      }
      .animate-float {
        animation: float-slow 7s ease-in-out infinite;
      }
      .animate-marquee {
        animation: marquee-x 28s linear infinite;
      }
      .animate-pulse-ring {
        animation: pulse-ring 2.8s ease-out infinite;
      }

      @media (prefers-reduced-motion: reduce) {
        * {
          animation-duration: 0.001ms !important;
          animation-iteration-count: 1 !important;
          transition-duration: 0.001ms !important;
        }
        html {
          scroll-behavior: auto;
        }
      }

      /* Top scroll progress bar */
      #scroll-bar {
        position: fixed;
        inset-inline: 0;
        top: 0;
        height: 2px;
        z-index: 60;
        transform-origin: left;
        transform: scaleX(0);
        background-image: var(--gradient-glow);
      }

      /* Nav */
      header.nav {
        position: fixed;
        inset-inline: 0;
        top: 0;
        z-index: 50;
        backdrop-filter: blur(0px);
        -webkit-backdrop-filter: blur(0px);
        background-color: rgba(255, 255, 255, 0);
        border-bottom: 1px solid rgba(6, 150, 164, 0);
        transition:
          backdrop-filter 0.35s ease,
          background-color 0.35s ease,
          border-color 0.35s ease;
      }
      header.nav.scrolled {
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
      }
      nav.nav-inner {
        margin-inline: auto;
        max-width: 80rem;
        height: 5rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding-inline: 1.5rem;
      }
      .brand {
        display: flex;
        align-items: center;
        gap: 0.65rem;
      }
      .brand img {
        height: 50px;
        width: auto;
      }
      .nav-links {
        display: none;
        align-items: center;
        gap: 2rem;
      }
      .nav-links a {
        font-size: 1rem;
        color: black;
        font-weight: 400;
        transition: color 0.2s;
      }
      .nav-links a:hover {
        color: var(--foreground);
      }
      @media (min-width: 768px) {
        .nav-links {
          display: flex;
        }
      }
      .btn-glow {
        border-radius: 999px;
        padding: 0.5rem 1.25rem;
        font-size: 1rem;
        font-weight: 600;
        background-image: var(--gradient-glow);
        color: var(--aqua-ink);
        transition: transform 0.25s ease;
        display: inline-block;
      }
      .btn-glow:hover {
        transform: scale(1.04);
      }

      /* Hero */
      section.hero {
        position: relative;
        min-height: 190vh;
      }
      .hero-sticky {
        position: sticky;
        top: 0;
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        padding-inline: 1.5rem;
        padding-top: 6rem;
      }
      .hero-copy {
        position: relative;
        z-index: 10;
        max-width: 48rem;
        text-align: center;
        will-change: transform, opacity;
      }
      .hero h1 {
        margin-top: 3.75rem;
        font-size: 2.75rem;
        line-height: 0.98;
        font-weight: 700;
      }
      @media (min-width: 640px) {
        .hero h1 {
          font-size: 3.75rem;
        }
      }
      @media (min-width: 768px) {
        .hero h1 {
          font-size: 4.5rem;
        }
      }
      .hero p.lede {
        margin-inline: auto;
        margin-top: 1.5rem;
        max-width: 36rem;
        color: var(--muted);
        font-size: 1rem;
      }
      @media (min-width: 640px) {
        .hero p.lede {
          font-size: 1.125rem;
        }
      }
      .hero .cta-row {
        margin-top: 2.25rem;
        display: flex;
        justify-content: center;
      }
      .hero .cta-row button {
        box-shadow: var(--shadow-float);
        padding: 0.875rem 1.75rem;
      }

      .hero-scene {
        position: relative;
        margin-top: 6rem;
        width: 100%;
        max-width: 72rem;
      }
      .hero-panel {
        position: relative;
        border-radius: 1rem;
        border: 1px solid var(--border);
        /* background-color: rgba(243, 253, 254, 0.7); */
        padding: 0.5rem;
        box-shadow: 0 35px 100px -20px rgba(6, 182, 212, 0.05);
        will-change: transform;
      }
      .hero-glow {
        position: absolute;
        inset: -4rem;
        z-index: -1;
        border-radius: 3rem;
        background-image: var(--gradient-glow);
        filter: blur(90px);
        pointer-events: none;
      }
      .hero-panel img {
        width: 100%;
        border-radius: 0.75rem;
      }

      /* Marquee */
      .marquee {
        position: relative;
        overflow: hidden;
        /* border-block: 1px solid var(--border); */
        background-color: transparent;
        padding-block: 2.25rem;
      }
      .marquee-track {
        display: flex;
        width: max-content;
        align-items: center;
        gap: 3.5rem;
      }
      .marquee-track .icon-item img {
        height: 70px;
        width: 70px;
        object-fit: contain;
      }
      .fade-l,
      .fade-r {
        position: absolute;
        inset-block: 0;
        width: 8rem;
        pointer-events: none;
        z-index: 2;
      }
      .fade-l {
        left: 0;
        background: linear-gradient(to right, var(--bg), transparent);
      }
      .fade-r {
        right: 0;
        background: linear-gradient(to left, var(--bg), transparent);
      }

      /* Metrics */
      .metrics {
        position: relative;
        padding-block: 6rem;
      }
      .metrics-grid {
        display: grid;
        gap: 2.5rem;
        grid-template-columns: repeat(2, 1fr);
      }
      @media (min-width: 1024px) {
        .metrics-grid {
          grid-template-columns: repeat(4, 1fr);
        }
      }
      .metric {
        border-left: 1px solid var(--border);
        padding-left: 1.25rem;
        opacity: 0;
        transform: translateY(30px);
        transition:
          opacity 0.6s ease,
          transform 0.6s ease;
      }
      .metric.in-view {
        opacity: 1;
        transform: translateY(0);
      }
      .metric .value {
        font-family: var(--font-display);
        font-size: 3rem;
        font-weight: 100;
      }
      @media (min-width: 640px) {
        .metric .value {
          font-size: 3rem;
        }
      }
      .metric p {
        margin-top: 0.75rem;
        font-size: 0.775rem;
        line-height: 1.6;
        color: var(--muted);
      }

      /* Showcase */
      section.showcase {
        position: relative;
        height: 360vh;
      }
      .showcase-sticky {
        position: sticky;
        top: 0;
        height: 100vh;
        display: flex;
        flex-direction: column;
        justify-content: center;
        overflow: hidden;
      }
      .showcase-head {
        margin-inline: auto;
        margin-bottom: 1.5rem;
        width: 100%;
        max-width: 80rem;
        padding-inline: 1.5rem;
      }
      .kicker {
        font-family: var(--font-display);
        font-size: 0.75rem;
        letter-spacing: 0.3em;
        color: var(--aqua-deep);
        text-transform: uppercase;
      }
      .showcase-head h2 {
        margin-top: 0.75rem;
        max-width: 36rem;
        font-size: 1.875rem;
        font-weight: 700;
      }
      @media (min-width: 640px) {
        .showcase-head h2 {
          font-size: 2.25rem;
        }
      }
      .showcase-track {
        display: flex;
        width: max-content;
        gap: 2rem;
        padding-inline: 1.5rem;
        will-change: transform;
      }
      .slide {
        width: 86vw;
        max-width: 1100px;
        flex-shrink: 0;
      }
      @media (min-width: 768px) {
        .slide {
          width: 78vw;
        }
      }
      .slide-inner {
        display: grid;
        height: 100%;
        align-items: center;
        gap: 2rem;
        border-radius: 1.5rem;
        padding: 1.5rem;
        grid-template-columns: 1fr;
      }
      @media (min-width: 768px) {
        .slide-inner {
          grid-template-columns: 1fr 1.25fr;
          padding: 2.25rem;
        }
      }
      .slide-kicker {
        font-family: var(--font-display);
        font-size: 0.75rem;
        letter-spacing: 0.3em;
        color: rgb(57, 104, 107);
        text-transform: uppercase;
      }
      .slide-inner h3 {
        margin-top: 1rem;
        font-size: 1.5rem;
        font-weight: 700;
      }
      @media (min-width: 640px) {
        .slide-inner h3 {
          font-size: 1.875rem;
        }
      }
      .slide-inner .body {
        margin-top: 1rem;
        font-size: 0.875rem;
        line-height: 1.7;
        color: var(--muted);
      }
      @media (min-width: 640px) {
        .slide-inner .body {
          font-size: 1rem;
        }
      }
      .slide-points {
        margin-top: 1.5rem;
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
      }
      .slide-points li {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.875rem;
      }
      .slide-points .bullet {
        width: 0.375rem;
        height: 0.375rem;
        border-radius: 999px;
        background-image: var(--gradient-glow);
      }
      .slide-art {
        transform: rotateY(-9deg) rotateX(4deg);
      }
      .showcase-progress {
        margin-inline: auto;
        margin-top: 2.5rem;
        height: 1px;
        width: 100%;
        max-width: 80rem;
        padding-inline: 1.5rem;
        background: var(--border-strong);
      }
      .showcase-progress-bar {
        height: 1px;
        width: 0%;
        background-image: var(--gradient-glow);
      }

      /* Channels */
      section.channels {
        position: relative;
        margin-inline: auto;
        max-width: 80rem;
        padding: 8rem 1.5rem;
      }
      .channels-header {
        text-align: center;
        max-width: 44rem;
        margin-inline: auto;
        margin-bottom: 3.5rem;
      }
      .channels-header h2 {
        font-size: 2.25rem;
        font-weight: 700;
        margin-top: 0.5rem;
      }
      .channels-header p {
        margin-top: 0.75rem;
        color: var(--muted);
        font-size: 1.05rem;
      }

      .channels-grid-centered {
        display: grid;
        align-items: center;
        gap: 2rem;
        grid-template-columns: 1fr;
      }
      @media (min-width: 1024px) {
        .channels-grid-centered {
          grid-template-columns: 1fr 1.1fr 1fr;
        }
      }
      .channels-col {
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
      }
      .cube-stage {
        display: flex;
        height: 380px;
        align-items: center;
        justify-content: center;
      }
      .cube {
        position: relative;
        width: 220px;
        height: 220px;
        will-change: transform;
      }
      .cube-face {
        position: absolute;
        inset: 0;
        display: grid;
        place-items: center;
        border-radius: 1rem;
        border: 1px solid rgba(6, 182, 212, 0.45);
        background-color: rgba(243, 253, 254, 0.95);
        font-family: var(--font-display);
        font-size: 2.25rem;
        font-weight: 700;
        box-shadow: var(--shadow-panel);
      }

      .platform-item-card {
        border-radius: 1rem;
        padding: 1.25rem;
        transition:
          transform 0.3s ease,
          border-color 0.3s ease;
      }
      .platform-item-card:hover {
        transform: translateY(-4px);
        border-color: var(--aqua-deep);
      }
      .platform-item-header {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 0.5rem;
      }
      .platform-item-header img {
        width: 28px;
        height: 28px;
        object-fit: contain;
      }
      .platform-item-card h3 {
        font-family: var(--font-display);
        font-size: 1.05rem;
        font-weight: 700;
      }
      .platform-item-card p {
        font-size: 0.85rem;
        line-height: 1.5;
        color: var(--muted);
      }

      /* Voices */
      .voices {
        position: relative;
        overflow: hidden;
        /* border-block: 1px solid var(--border); */
        /* background-color: var(--ink); */
        padding-block: 7rem;
      }
      .voices-inner {
        position: relative;
        margin-inline: auto;
        max-width: 56rem;
        padding-inline: 1.5rem;
      }
      .voices > .kicker-wrap {
        text-align: center;
      }
      .quote-stage {
        position: relative;
        margin-top: 2.5rem;
        height: 300px;
      }
      @media (min-width: 640px) {
        .quote-stage {
          height: 260px;
        }
      }
      blockquote {
        position: absolute;
        inset: 0;
        margin: 0;
        border-radius: 1.5rem;
        padding: 2rem;
        text-align: center;
        cursor: grab;
        touch-action: pan-y;
        transition:
          opacity 0.6s cubic-bezier(0.16, 1, 0.3, 1),
          transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
      }
      @media (min-width: 640px) {
        blockquote {
          padding: 3rem;
        }
      }
      blockquote p {
        font-family: var(--font-display);
        font-size: 1.25rem;
        line-height: 1.4;
        font-weight: 500;
      }
      @media (min-width: 640px) {
        blockquote p {
          font-size: 1.5rem;
        }
      }
      blockquote footer {
        margin-top: 1.75rem;
        font-size: 0.875rem;
        color: var(--muted);
      }
      blockquote footer span {
        color: var(--foreground);
        font-weight: 700;
      }
      .voices-dots {
        margin-top: 2rem;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.75rem;
      }
      .voices-dots button {
        height: 0.375rem;
        border-radius: 999px;
        width: 1rem;
        background: var(--border-strong);
        transition: all 0.3s;
      }
      .voices-dots button.active {
        width: 2.5rem;
        background-image: var(--gradient-glow);
      }

      /* ============ About Section ============ */
      section.about {
        position: relative;
        padding-block: 5rem 6rem;
        max-width: 90rem;
        margin-inline: auto;
        padding-inline: 1.5rem;
      }
      .about-card {
        position: relative;
        /* border-radius: 2rem; */
        padding: 3rem 2.5rem;
        display: grid;
        grid-template-columns: 1fr;
        gap: 3rem;
        align-items: center;
        overflow: hidden;
      }
      @media (min-width: 992px) {
        .about-card {
          grid-template-columns: 1.2fr 0.8fr;
          padding: 4rem 4rem;
        }
      }
      .about-kicker {
        font-family: var(--font-display);
        font-size: 0.8rem;
        letter-spacing: 0.25em;
        color: var(--aqua-deep);
        text-transform: uppercase;
        font-weight: 700;
        margin-bottom: 0.75rem;
      }
      .about-title {
        font-size: 2.25rem;
        font-weight: 700;
        line-height: 1.15;
        margin-bottom: 1.25rem;
        color: var(--foreground);
      }
      @media (min-width: 640px) {
        .about-title {
          font-size: 2.6rem;
        }
      }
      .about-lead {
        font-size: 1.05rem;
        line-height: 1.7;
        color: var(--muted);
        margin-bottom: 2rem;
      }
      .about-highlights {
        display: grid;
        grid-template-columns: repeat(1, 1fr);
        gap: 1rem;
      }
      @media (min-width: 640px) {
        .about-highlights {
          grid-template-columns: repeat(2, 1fr);
          gap: 1.25rem;
        }
      }
      .about-pill {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        background: #ffffff;
        /* border: 1px solid var(--border); */
        border-radius: 1rem;
        padding: 0.85rem 1.15rem;
        box-shadow: 0 4px 15px rgba(6, 162, 162, 0.06);
        transition:
          transform 0.25s ease,
          border-color 0.25s ease;
      }
      .about-pill:hover {
        transform: translateY(-3px);
        border-color: var(--aqua-deep);
      }
      .about-pill-icon {
        width: 38px;
        height: 38px;
        border-radius: 0.6rem;
        background: var(--panel-strong);
        display: grid;
        place-items: center;
        font-size: 1.2rem;
        flex-shrink: 0;
      }
      .about-pill-text strong {
        display: block;
        font-size: 0.95rem;
        color: var(--foreground);
        font-weight: 700;
      }
      .about-pill-text span {
        font-size: 0.8rem;
        color: var(--muted);
      }
      .about-visual {
        position: relative;
        display: flex;
        flex-direction: column;
        /* gap: 1.25rem; */
      }
      .about-stat-box {
        background: #ffffff;
        border-radius: 1.5rem;
        padding: 2rem;
        /* border: 1px solid var(--border-strong); */
        box-shadow: 0 20px 40px -15px rgba(7, 38, 44, 0.08);
        text-align: center;
      }
      .about-stat-number {
        font-family: var(--font-display);
        font-size: 3.75rem;
        font-weight: 300;
        color: var(--aqua-ink);
        background: linear-gradient(135deg, #023238, #3fa19d);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
      }
      .about-stat-label {
        font-size: 0.9rem;
        color: var(--muted);
        margin-top: 0.25rem;
        font-weight: 500;
      }

      /* ============ Mockup Window inside Showcase Cards ============ */
      .mock-window {
        border-radius: 1rem;
        border: 1px solid var(--border-strong);
        background: #ffffff;
        box-shadow: var(--shadow-panel);
        overflow: hidden;
        display: flex;
        flex-direction: column;
        height: 100%;
        min-height: 260px;
      }
      .mock-top-bar {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.6rem 0.9rem;
        background: #e6f6f7;
        border-bottom: 1px solid var(--border);
      }
      .mock-dot-item {
        width: 10px;
        height: 10px;
        border-radius: 50%;
      }
      .mock-dot-item.red {
        background: #ff5f56;
      }
      .mock-dot-item.yellow {
        background: #ffbd2e;
      }
      .mock-dot-item.green {
        background: #27c93f;
      }
      .mock-url-pill {
        margin-left: 0.5rem;
        font-family: var(--font-display);
        font-size: 0.75rem;
        color: var(--aqua-deep);
        background: rgba(255, 255, 255, 0.85);
        padding: 0.2rem 0.75rem;
        border-radius: 999px;
        border: 1px solid var(--border);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }
      .mock-img-container {
        position: relative;
        flex: 1;
        width: 100%;
        height: calc(100% - 35px);
        overflow: hidden;
        background: #f4fbfb;
      }
      .mock-img-container img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: top;
        transition: transform 0.5s ease;
      }
      .slide-inner:hover .mock-img-container img {
        transform: scale(1.03);
      }

      /* ============ Closing / Footer with White Background, Logo at Bottom & Overlay ============ */
     footer.closing {
    position: relative;
    overflow: hidden;
    background-color: #ffffff;
    color: var(--foreground);
    padding-top: 3rem;
    padding-bottom: 1rem;
    border-top: 1px solid #dbdbdb;
}
      .footer-bg-logo {
        position: absolute;
        inset-inline: 0;
        bottom: 0;
        height: 280px;
        background-image: url("./assets/vision_code_b1_white.webp");
        background-repeat: no-repeat;
        background-position: center bottom;
        background-size: 700px auto;
        opacity: 0.18;
        filter: brightness(0) contrast(100) hue-rotate(0);
        pointer-events: none;
        z-index: 1;
      }
      .footer-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(
          180deg,
          rgba(255, 255, 255, 0.26) 0%,
          rgba(243, 253, 254, 0.18) 40%,
          rgba(255, 255, 255, 0.05) 100%
        );
        pointer-events: none;
        z-index: 2;
      }
      .footer-relative-content {
        position: relative;
        z-index: 10;
      }

      /* CLEAN & SIMPLE CONTACT WORKSPACE CARD */
      .contact-workspace-card {
        position: relative;
        width: 100%;
        max-width: 64rem;
        margin-inline: auto;
        margin-top: 4rem;
        border-radius: 2.5rem;
        /* border: 1px solid var(--border-strong); */
        /* background: rgba(243, 253, 254, 0.92); */
        padding: 4.5rem 3.5rem;
        backdrop-filter: blur(20px);
        /* box-shadow: 0 40px 100px -20px rgba(6, 182, 212, 0.25); */
      }

      .contact-workspace-card h2 {
        font-size: 2.25rem;
        font-weight: 700;
        text-align: center;
        margin-bottom: 0.5rem;
      }
      @media (min-width: 640px) {
        .contact-workspace-card h2 {
          font-size: 2.75rem;
        }
      }

      .contact-workspace-card p.form-desc {
        text-align: center;
        color: var(--muted);
        font-size: 1rem;
        margin-bottom: 2.5rem;
        max-width: 36rem;
        margin-inline: auto;
        line-height: 1.6;
      }

      .form-grid-layout {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.25rem;
      }
      @media (min-width: 768px) {
        .form-grid-layout {
          grid-template-columns: 1fr 1fr;
        }
        .form-group.full-width {
          grid-column: span 2;
        }
      }

      .form-group {
        margin-bottom: 0;
      }
      .form-group label {
        display: block;
        font-size: 0.875rem;
        font-weight: 600;
        margin-bottom: 0.4rem;
        color: var(--foreground);
      }
      .form-control {
        width: 100%;
        padding: 0.9rem 1.2rem;
        border-radius: 0.85rem;
        background: #ffffff;
        border: 1px solid var(--input-border);
        color: var(--foreground);
        font-family: inherit;
        font-size: 0.95rem;
        outline: none;
        transition:
          border-color 0.2s,
          box-shadow 0.2s;
      }
      .form-control:focus {
        border-color: var(--aqua-deep);
        box-shadow: 0 0 12px rgba(0, 201, 183, 0.25);
      }

      .btn-submit-inline {
          width: 100%;
          margin-top: 1.5rem;
          padding: 1.05rem 2rem;
          font-family: var(--font-display);
          font-size: 1.1rem;
          font-weight: 700;
          letter-spacing: -0.01em;
          border-radius: 999px;
          background: linear-gradient(135deg, #3fa19d, #023238);
          color: #ffffff;
          border: 1px solid var(--aqua-deep);
          box-shadow: 0 14px 40px -8px rgba(6, 162, 149, 0.45);
          transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
          cursor: pointer;
          display: flex;
          align-items: center;
          justify-content: center;
          gap: 0.5rem;
          max-width: 360px;
          margin: 15px auto;
          padding-top: 20p;
      }
      .btn-submit-inline:hover {
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 20px 50px -6px rgba(6, 162, 149, 0.6);
        background: linear-gradient(135deg, #03444c, #48b4b0);
      }
      .btn-submit-inline:active {
        transform: translateY(0) scale(0.99);
      }

      /* Footer Grid & Typography */
      .footer-grid {
        max-width: 80rem;
        margin-inline: auto;
        padding-inline: 1.5rem;
        display: grid;
        grid-template-columns: 1fr;
        gap: 3rem;
        margin-top: 2rem;
        margin-bottom: 4rem;
      }
      @media (min-width: 768px) {
        .footer-grid {
          grid-template-columns: 2fr 1fr 1fr;
        }
      }
      .footer-brand img {
        height: 36px;
        width: auto;
        filter: invert(1) brightness(0.2) sepia(1) hue-rotate(140deg);
      }
      .footer-brand p {
        margin-top: 1.25rem;
        color: var(--muted);
        max-width: 26rem;
        font-size: 0.98rem;
        line-height: 1.65;
      }
      .footer-brand p strong {
        color: var(--foreground);
      }
      .footer-col h4 {
        font-size: 1rem;
        font-weight: 700;
        color: var(--foreground);
        margin-bottom: 1rem;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        font-family: var(--font-display);
      }
      .footer-col ul {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
      }
      .footer-col a {
        color: var(--muted);
        font-size: 0.98rem;
        font-weight: 600;
        transition: all 0.25s ease;
      }
      .footer-col a:hover {
        color: var(--aqua-deep);
      }

      .footer-bottom-bar {
        text-align: center;
        padding-top: 2rem;
        font-size: 0.9rem;
        color: var(--muted);
        border-top: 1px solid var(--border);
        max-width: 80rem;
        margin-inline: auto;
        padding-inline: 1.5rem;
      }
      .footer-bottom-bar span {
        color: var(--foreground);
        font-weight: 600;
      }
      .foot-text {
        text-align: center;
      }
      ul.cont-foot {
          margin-bottom: 20px;
      }

      .foot-text a {
      font-weight: 600;
    }

    </style>
  </head>
  <body>
    <div id="scroll-bar"></div>

    <header class="nav" id="nav">
      <nav class="nav-inner">
        <a href="#top" class="brand">
          <img
            src="./assets/vision_code_b1_white.webp"
            alt="logo"
            height="30px"
          />
        </a>
        <ul class="nav-links">
          <li><a href="#product">Product</a></li>
          <li><a href="#workflow">Workflow</a></li>
          <li><a href="#channels">Channels</a></li>
          <li><a href="#features">Features</a></li>
          <li><a href="about.html">About Us</a></li>
        </ul>
        <button class="btn-glow scrollToContact">Create your workspace</button>
      </nav>
    </header>

    <main>
      <!-- HERO -->
      <section class="hero" id="top">
        <div
          class="pointer-none grid-lines"
          style="position: absolute; inset: 0; opacity: 0.5"
        ></div>
        <div
          class="pointer-none veil"
          style="position: absolute; inset-inline: 0; top: 0; height: 80vh"
        ></div>

        <div class="hero-sticky">
          <div class="hero-copy" id="hero-copy">
            <!-- PILL REMOVED AS REQUESTED -->
            <h1>Want an easy social media Handling ?</h1>

            <p class="lede">
              Let's Create ease of social media management Together.
            </p>

            <div class="cta-row">
              <button class="btn-glow scrollToContact">
                Create your workspace
              </button>
            </div>
          </div>

          <div class="scene hero-scene" style="height: 90vh">
            <div class="preserve-3d hero-panel" id="hero-panel" style="height: 90vh">
              <div class="hero-glow" id="hero-glow"></div>
              <img src="assets/dash.jpg" height="100%" alt="dashboard"/>
            </div>
          </div>
        </div>
      </section>

      <!-- ABOUT US SECTION -->
      <section class="about" id="about">
        <div class="about-card">
          <div>
            <p class="about-kicker">About Vision Code-B</p>
            <h2 class="about-title">
              Engineered for seamless multi-channel social media execution
            </h2>
            <p class="about-lead">
              The <strong>Vision Code-B</strong> is a  digital solutions and social media management
              ecosystem. We built Vision Code-B to empower modern brands,
              agencies, and enterprises to streamline their entire publishing,
              engagement, and reporting workflow from one unified control
              center.
            </p>

            <div class="about-highlights">
              <div class="about-pill">
                <div class="about-pill-text">
                  <strong>Turnkey Setup</strong>
                  <span>Pre-configured by our team</span>
                </div>
              </div>
              <div class="about-pill">
                <div class="about-pill-text">
                  <strong>5+ Networks</strong>
                  <span>All major platforms connected</span>
                </div>
              </div>
              <div class="about-pill">
                <div class="about-pill-text">
                  <strong>50ms Sync</strong>
                  <span>Real-time thin-client speed</span>
                </div>
              </div>
              <div class="about-pill">
                <div class="about-pill-text">
                  <strong>Role Security</strong>
                  <span>Enterprise governance</span>
                </div>
              </div>
            </div>
          </div>

          <div class="about-visual">
            <div class="about-stat-box">
              <div class="about-stat-number">100%</div>
              <div class="about-stat-label">Multi-channel central control</div>
            </div>
            <div class="about-stat-box">
              <div class="about-stat-number">24 / 7</div>
              <div class="about-stat-label">
                Automated post queue &amp; scheduling
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- MARQUEE -->
      <div class="marquee">
        <div class="marquee-track animate-marquee" id="marquee-track">
        </div>
        <div class="fade-l"></div>
        <div class="fade-r"></div>
      </div>

      <!-- METRICS -->
      <section class="metrics max-w-7xl px-6" id="product">
        <div class="metrics-grid">
          <div class="metric" data-to="100" data-suffix="%">
            <span class="value"
              ><span class="num">0</span
              ><span class="text-gradient suffix">%</span></span
            >
            <p>unified multi-channel control</p>
          </div>
          <div class="metric" data-to="50" data-suffix="ms">
            <span class="value"
              ><span class="num">0</span
              ><span class="text-gradient suffix">ms</span></span
            >
            <p>thin-client sync speed</p>
          </div>
          <div class="metric" data-to="24" data-suffix="/7">
            <span class="value"
              ><span class="num">0</span
              ><span class="text-gradient suffix">/7</span></span
            >
            <p>automated post queue &amp; scheduling</p>
          </div>
          <div class="metric" data-to="100" data-suffix="%">
            <span class="value"
              ><span class="num">0</span
              ><span class="text-gradient suffix">%</span></span
            >
            <p>turnkey setup by Vision Art Infotech</p>
          </div>
        </div>
      </section>

      <!-- SHOWCASE -->
      <section class="showcase" id="workflow">
        <div class="showcase-sticky">
          <div class="showcase-head">
            <p class="kicker">Features</p>
            <h2>Why Vision Code-B</h2>
          </div>

          <div class="showcase-track" id="showcase-track">
            <!-- Slide 1 -->
            <article class="slide">
              <div class="slide-inner">
                <div>
                  <p class="slide-kicker">01 — Posting</p>
                  <h3>Seamlessly Post across all the Platform in one click</h3>
                  <p class="body">
                    Easy and reliable posting to all the selected platforms with just one click. Write content Upload media and post, No more manual posting on all your social media platforms.
                  </p>
                  <ul class="slide-points">
                    <li>
                      <span class="bullet"></span>Image and video upload supported.
                    </li>
                    <li><span class="bullet"></span>Select Deselect Platforms</li>
                    <li><span class="bullet"></span>On-time and In future Scheduling</li>
                  </ul>
                </div>
                <div class="scene">
                  <div
                    class="preserve-3d slide-art mock-window"
                    style="aspect-ratio: 4/3"
                  >
                    <div class="mock-img-container">
                      <img
                        src="assets/post.jpeg"
                        alt="Plan Workflow Campaign Calendar"
                      />
                    </div>
                  </div>
                </div>
              </div>
            </article>

            <!-- Slide 2 -->
            <article class="slide">
              <div class="slide-inner">
                <div>
                  <p class="slide-kicker">02 — SEO Analytics</p>
                  <h3>Intigrated SEO Analytics Page</h3>
                  <p class="body">
                   Track the Website page ranking and the clicks on just one page Easy and simple, No extra efforts needed.  
                  </p>
                  <ul class="slide-points">
                    <li><span class="bullet"></span>Track Page Rank</li>
                    <li><span class="bullet"></span>Monitor Clicks and engagement ration of website</li>
                    <li><span class="bullet"></span>Easy and simple handling</li>
                  </ul>
                </div>
                <div class="scene">
                  <div class="preserve-3d slide-art mock-window"
                    style="aspect-ratio: 4/3">
                    <div class="mock-img-container">
                      <img src="assets/seo.jpeg" alt="Engage Unified Triage Inbox"/>
                    </div>
                  </div>
                </div>
              </div>
            </article>

            <!-- Slide 3 -->
            <article class="slide">
              <div class="slide-inner">
                <div>
                  <p class="slide-kicker">03 — Social Media Analytics</p>
                  <h3>All in one social media analytics</h3>
                  <p class="body">
                    Complete analysis of all the social media platforms, Clicks, engagement, followers, reach and much more on just one page. Easy and simple handling.
                  </p>
                  <ul class="slide-points">
                    <li><span class="bullet"></span>Complete analysis of all the social media platforms</li>
                    <li><span class="bullet"></span>Clicks, engagement, followers, reach and much more</li>
                    <li><span class="bullet"></span>Easy and simple handling</li>
                  </ul>
                </div>
                <div class="scene">
                  <div
                    class="preserve-3d slide-art mock-window"
                    style="aspect-ratio: 4/3"
                  >
                    <div class="mock-img-container">
                      <img
                        src="assets/dashboard_home.PNG"
                        alt="Measure Realtime Analytics Dashboard"
                      />
                    </div>
                  </div>
                </div>
              </div>
            </article>
          </div>

          <div class="showcase-progress">
            <div class="showcase-progress-bar" id="showcase-progress-bar"></div>
          </div>
        </div>
      </section>

      <!-- CHANNELS -->
      <section class="channels" id="channels">
        <div class="channels-header">
          <p class="kicker">Every channel</p>
          <h2>All Platforms - One Place</h2>
          <p>
            Vision Code-B integrates deeply with top social networks and web
            plugins from one central command dashboard.
          </p>
        </div>

        <div class="channels-grid-centered">
          <!-- LEFT SIDE: 3 PLATFORMS -->
          <div class="channels-col">
            <div class="platform-item-card glass">
              <div class="platform-item-header">
                <img
                  src="assets/icons/facebook.svg"
                  alt="Instagram & Facebook"
                />
                <h3>facebook</h3>
              </div>
              <p>
                Post and schedule post for your page.
              </p>
            </div>

            <div class="platform-item-card glass">
              <div class="platform-item-header">
                <img
                  src="assets/icons/google_search.svg"
                  alt="Google Search & GMB"
                />
                <h3>Google Search Console</h3>
              </div>
              <p>
                Get your website anlytics data on the Dashboard.
              </p>
            </div>

            <div class="platform-item-card glass">
              <div class="platform-item-header">
                <img src="assets/icons/youtube.svg" alt="YouTube Shorts" />
                <h3>YouTube Shorts</h3>
              </div>
              <p>
                Publish Video and shorts on the chennel alogside with other Platforms.
              </p>
            </div>
          </div>

          <!-- CENTER COLUMN: 3D ROTATING CUBE STAGE -->
          <div class="scene cube-stage">
            <div class="preserve-3d cube" id="cube">
              <div class="cube-face" style="transform: translateZ(110px)">
                <img src="assets/icons/google_search.svg" alt="" />
              </div>
              <div class="cube-face" style="transform: rotateY(90deg) translateZ(110px)">
                <img src="assets/icons/youtube.svg" alt="" />
              </div>
              <div class="cube-face" style="transform: rotateY(180deg) translateZ(110px)">
                <img src="assets/icons/google.svg" alt="" />
              </div>
              <div class="cube-face" style="transform: rotateY(-90deg) translateZ(110px)">
                <img src="assets/icons/instagram.svg" alt="" />
              </div>
              <div class="cube-face" style="transform: rotateX(90deg) translateZ(110px)">
                <img src="assets/icons/linkedin.svg" alt="" />
              </div>
              <div class="cube-face" style="transform: rotateX(-90deg) translateZ(110px)">
                <img src="assets/icons/facebook.svg" alt="" />
              </div>
            </div>
          </div>

          <!-- RIGHT SIDE: 3 PLATFORMS -->
          <div class="channels-col">
            <div class="platform-item-card glass">
              <div class="platform-item-header">
                <img src="assets/icons/linkedin.svg" alt="LinkedIn B2B" />
                <h3>LinkedIn</h3>
              </div>
              <p>
                Posting the images and content to your linkedin Account.
              </p>
            </div>

            <div class="platform-item-card glass">
              <div class="platform-item-header">
                <img src="assets/icons/instagram.svg" alt="WordPress Plugin" />
                <h3>Instagram</h3>
              </div>
              <p>
                Publish posts & reels from one place.
              </p>
            </div>

            <div class="platform-item-card glass">
              <div class="platform-item-header">
                <img src="assets/icons/google.svg" alt="Google Ecosystem" />
                <h3>Google My Business</h3>
              </div>
              <p>
                Posting Content to your My buisness accounts page.
              </p>
            </div>
          </div>
        </div>
      </section>

      <!-- VOICES -->
      <section class="voices" id="features">
        <div class="pointer-none grid-lines"
          style="position: absolute; inset: 0; opacity: 0.4"></div>
        <div class="voices-inner">
          <p class="kicker" style="text-align: center">Features Showcase</p>

          <div class="scene quote-stage">
            <blockquote class="preserve-3d glass" id="quote-box">
              <p id="quote-text"></p>
              <footer id="quote-footer"></footer>
            </blockquote>
          </div>

          <div class="voices-dots" id="voices-dots"></div>
        </div>
      </section>
      <div class="contact-workspace-card mt-4" id="contact-workspace-card">
        <h2>
          Put your whole social operation<span class="text-gradient">
            in orbit</span
          >
        </h2>
        <p class="form-desc">
          Delivered pre-installed when Vision Art Infotech builds your company
          website. Fill out your details below to launch your workspace.
        </p>

        <form id="workspace-form" action="sendcontact.php" method="POST">
          <div class="form-grid-layout">
            <div class="form-group">
              <label for="full-name">Full Name *</label>
              <input type="text" name="fname" id="full-name" class="form-control" placeholder="Your Name" required/>
            </div>

            <div class="form-group">
              <label for="work-email">Work Email Address *</label>
              <input type="email" name="email" id="work-email" class="form-control" placeholder="abc@gmail.com" required/>
            </div>

            <div class="form-group">
              <label for="work-email">Phone Number *</label>
              <input type="text" name="phone" class="form-control" placeholder="Your Phone Number" required/>
            </div>

            <div class="form-group">
              <label for="workspace-name">Company / Workspace Name *</label>
              <input type="text" name="company" id="workspace-name" class="form-control" placeholder="Company" required/>
            </div>

            <div class="form-group full-width">
              <label for="requirements" >Tell Us About Your Company </label >
              <textarea id="requirements" name="message" class="form-control" rows="3" placeholder="Tell us about your requirements..."></textarea>
            </div>
          </div>

          <button type="submit" class="btn-submit-inline">
            Submit &amp; Launch Workspace →
          </button>
        </form>
      </div>

    </main>

    <!-- FOOTER WITH LOGO BACKGROUND & OVERLAY -->
    <footer class="closing" id="closing">
      <!-- Watermark logo background -->
      <div class="footer-bg-logo"></div>
      <!-- Radial overlay layer for legibility -->
      <div class="footer-overlay"></div>

      <!-- Foreground visible texts -->
      <div class="footer-relative-content">
        <div class="footer-grid">
          <div class="footer-brand">
            <p>
              Vision Code-B is the social command center developed by
              <strong>Vision Art Infotech</strong>, pre-installed on custom
              website projects crafted by our company.
            </p>
          </div>

          <div class="footer-col">
            <h4>Navigation</h4>
            <ul>
              <li><a href="#top">Home</a></li>
              <li><a href="#product">Product</a></li>
              <li><a href="#workflow">Workflow</a></li>
              <li><a href="#channels">Channels</a></li>
              <li><a href="#features">Features</a></li>
            </ul>
          </div>

          <div class="footer-col">
            <h4 >Contact Details</h4>
            <ul class="cont-foot">
              <li>
                <a href="tel:+919427180711">+91 94271 80711</a>
              </li>
              <li>
                <a href="terms-and-conditions.php">info@visioncodeb.com</a>
              </li>
            </ul>
            <h4>Company &amp; Legal</h4>
            <ul>
              <li>
                <a href="privacy-policy.php">Privacy Policy</a>
              </li>
              <li>
                <a href="terms-and-conditions.php">Terms and Conditions</a>
              </li>
              <li>
                <a href="data-deletion.php">Data Deletion</a>
              </li>
            </ul>
          </div>
        
      </div>
      <p class="foot-text">&copy; 2026 <a href="https://visionartinfotech.com/" target="_blank">Vision Art Infotech</a>. All rights reserved. <a href="https://visioncodeb.com/" target="_blank">Vision Code B</a> — Powered by Vision Art Infotech.</p>
      </footer>

    <script>
      (function () {
        "use strict";

        var reduceMotion = window.matchMedia(
          "(prefers-reduced-motion: reduce)",
        ).matches;

        function clamp(v, min, max) {
          return Math.min(max, Math.max(min, v));
        }
        function lerp(a, b, t) {
          return a + (b - a) * t;
        }

        var platformIcons = [
          { name: "Instagram", src: "assets/icons/instagram.svg" },
          { name: "Facebook", src: "assets/icons/facebook.svg" },
          { name: "Google Business", src: "assets/icons/google_search.svg" },
          { name: "Google Search", src: "assets/icons/google.svg" },
          { name: "YouTube", src: "assets/icons/youtube.svg" },
          { name: "LinkedIn", src: "assets/icons/linkedin.svg" },
          { name: "WordPress Blog", src: "assets/icons/blog.svg" },
        ];

        var track = document.getElementById("marquee-track");
        if (track) {
          var doubledIcons = platformIcons
            .concat(platformIcons)
            .concat(platformIcons);
          track.innerHTML = doubledIcons
            .map(function (item) {
              return (
                '<div class="icon-item" title="' +
                item.name +
                '">' +
                '<img src="' +
                item.src +
                '" alt="' +
                item.name +
                '" />' +
                "</div>"
              );
            })
            .join("");
        }

        var navEl = document.getElementById("nav");
        var scrollBar = document.getElementById("scroll-bar");

        var heroSection = document.querySelector("section.hero");
        var heroCopy = document.getElementById("hero-copy");
        var heroPanel = document.getElementById("hero-panel");
        var heroGlow = document.getElementById("hero-glow");

        var showcaseSection = document.getElementById("workflow");
        var showcaseTrack = document.getElementById("showcase-track");
        var showcaseProgressBar = document.getElementById(
          "showcase-progress-bar",
        );
        var slideCount = document.querySelectorAll(".slide").length;
        var smoothShowcase = 0;

        var channelsSection = document.getElementById("channels");
        var cube = document.getElementById("cube");

        var metrics = document.querySelectorAll(".metric");
        var metricsAnimated = new WeakSet();

        function animateCounter(el) {
          var to = parseFloat(el.getAttribute("data-to"));
          var numEl = el.querySelector(".num");
          if (!numEl) return;
          var decimals = to % 1 !== 0 ? 1 : 0;
          if (reduceMotion) {
            numEl.textContent = to.toFixed(decimals);
            return;
          }
          var start = null;
          var duration = 1600;
          function ease(t) {
            return 1 - Math.pow(1 - t, 3);
          }
          function step(ts) {
            if (start === null) start = ts;
            var t = clamp((ts - start) / duration, 0, 1);
            var v = to * ease(t);
            numEl.textContent = v.toFixed(decimals);
            if (t < 1) requestAnimationFrame(step);
            else numEl.textContent = to.toFixed(decimals);
          }
          requestAnimationFrame(step);
        }

        var metricsObserver = new IntersectionObserver(
          function (entries) {
            entries.forEach(function (entry) {
              if (entry.isIntersecting) {
                entry.target.classList.add("in-view");
                if (!metricsAnimated.has(entry.target)) {
                  metricsAnimated.add(entry.target);
                  animateCounter(entry.target);
                }
                metricsObserver.unobserve(entry.target);
              }
            });
          },
          { threshold: 0.2, rootMargin: "-60px 0px" },
        );
        metrics.forEach(function (m) {
          metricsObserver.observe(m);
        });

        var revealTargets = document.querySelectorAll(".platform-item-card");
        var revealObserver = new IntersectionObserver(
          function (entries) {
            entries.forEach(function (entry) {
              if (entry.isIntersecting) {
                entry.target.classList.add("in-view");
                revealObserver.unobserve(entry.target);
              }
            });
          },
          { threshold: 0.15, rootMargin: "-60px 0px" },
        );
        revealTargets.forEach(function (t) {
          revealObserver.observe(t);
        });

        /* ---------- voices 3D card carousel ---------- */
        var quotes = [
          {
            quote:
              "Manage all your connected social media accounts from one centralized dashboard, making it easier to handle your social presence across multiple platforms.",
            name: "",
            role: "Core Dashboard Feature 01",
          },
          {
            quote:
              "Create engaging content and schedule posts in advance, helping you maintain a consistent and well-planned social media presence.",
            name: "",
            role: "Core Dashboard Feature 02",
          },
          {
            quote:
              "Connect and manage multiple social media accounts through a simple and secure dashboard, giving you easy access to all your connected platforms.",
            name: "",
            role: "Core Dashboard Feature 03",
          },
          {
            quote:
              "View, filter, and manage your published, scheduled, and previous social media posts, keeping your entire content activity organized in one place.",
            name: "",
            role: "Core Dashboard Feature 04",
          },
          {
            quote:
              "Track your social media performance with important insights and metrics, helping you understand your content results and overall account activity.",
            name: "",
            role: "Core Dashboard Feature 05",
          },
        ];

        var quoteBox = document.getElementById("quote-box");
        var quoteText = document.getElementById("quote-text");
        var quoteFooter = document.getElementById("quote-footer");
        var dotsWrap = document.getElementById("voices-dots");
        var vIndex = 0;
        var vTimer = null;

        if (dotsWrap) {
          quotes.forEach(function (q, i) {
            var b = document.createElement("button");
            b.setAttribute("aria-label", "Show feature: " + q.name);
            if (i === 0) b.classList.add("active");
            b.addEventListener("click", function () {
              goToQuote(i);
              resetVoicesTimer();
            });
            dotsWrap.appendChild(b);
          });
        }

        function renderQuote(dir) {
          var q = quotes[vIndex];
          if (!quoteText || !quoteFooter || !quoteBox) return;
          if (reduceMotion) {
            quoteText.textContent = "\u201C" + q.quote + "\u201D";
            quoteFooter.innerHTML = "<span>" + q.name + "</span>" + q.role;
            updateDots();
            return;
          }
          quoteBox.style.transition = "none";
          quoteBox.style.opacity = "0";
          quoteBox.style.transform =
            "translateX(" +
            dir * 220 +
            "px) rotateY(" +
            dir * -35 +
            "deg) scale(.9)";
          void quoteBox.offsetWidth;
          quoteText.textContent = "\u201C" + q.quote + "\u201D";
          quoteFooter.innerHTML = "<span>" + q.name + "</span> " + q.role;
          requestAnimationFrame(function () {
            quoteBox.style.transition =
              "opacity .7s cubic-bezier(.16,1,.3,1), transform .7s cubic-bezier(.16,1,.3,1)";
            quoteBox.style.opacity = "1";
            quoteBox.style.transform = "translateX(0) rotateY(0) scale(1)";
          });
          updateDots();
        }

        function updateDots() {
          if (!dotsWrap) return;
          Array.prototype.forEach.call(dotsWrap.children, function (btn, i) {
            btn.classList.toggle("active", i === vIndex);
          });
        }

        function goToQuote(i) {
          var dir = i > vIndex ? 1 : -1;
          vIndex = i;
          renderQuote(dir);
        }

        function nextQuote(dir) {
          vIndex = (vIndex + dir + quotes.length) % quotes.length;
          renderQuote(dir);
        }

        function resetVoicesTimer() {
          if (vTimer) clearInterval(vTimer);
          vTimer = setInterval(function () {
            nextQuote(1);
          }, 6000);
        }

        renderQuote(1);
        resetVoicesTimer();

        if (quoteBox) {
          (function () {
            var startX = null;
            quoteBox.addEventListener("pointerdown", function (e) {
              startX = e.clientX;
              quoteBox.style.cursor = "grabbing";
            });
            window.addEventListener("pointerup", function (e) {
              if (startX === null) return;
              var dx = e.clientX - startX;
              startX = null;
              quoteBox.style.cursor = "grab";
              if (dx < -60) {
                nextQuote(1);
                resetVoicesTimer();
              } else if (dx > 60) {
                nextQuote(-1);
                resetVoicesTimer();
              }
            });
          })();
        }

        /* ---------- SMOOTH SCROLL TO CONTACT CARD ---------- */
        document.querySelectorAll(".scrollToContact").forEach(function (btn) {
          btn.addEventListener("click", function (e) {
            e.preventDefault();
            var target = document.getElementById("contact-workspace-card");
            if (target) {
              target.scrollIntoView({ behavior: "smooth", block: "center" });
            }
          });
        });

        /* ---------- scroll-linked animation loop ---------- */
        function raf() {
          var scrollY = window.scrollY || window.pageYOffset;
          var vh = window.innerHeight;
          var docHeight = document.documentElement.scrollHeight;

          var total = docHeight - vh;
          var pageProgress = total > 0 ? clamp(scrollY / total, 0, 1) : 0;
          if (scrollBar) scrollBar.style.transform = "scaleX(" + pageProgress + ")";

          if (navEl) {
            if (scrollY > 160) navEl.classList.add("scrolled");
            else navEl.classList.remove("scrolled");
          }

          if (heroSection && heroCopy && heroPanel) {
            var heroTop = heroSection.offsetTop;
            var heroHeight = heroSection.offsetHeight;
            var heroRange = heroHeight - vh;
            var heroProgress =
              heroRange > 0 ? clamp((scrollY - heroTop) / heroRange, 0, 1) : 0;
            var heroLocal = clamp(heroProgress / 0.6, 0, 1);

            var rotateX = lerp(26, 0, heroLocal);
            var scale = lerp(0.86, 1.04, heroLocal);
            var panelY = lerp(0, -120, heroProgress);
            var glowOpacity = lerp(0.9, 0.25, heroLocal);
            var copyY = lerp(0, -160, heroProgress);
            var copyOpacity = lerp(1, 0, clamp(heroProgress / 0.5, 0, 1));

            heroCopy.style.transform = "translateY(" + copyY + "px)";
            heroCopy.style.opacity = copyOpacity;
            heroPanel.style.transform =
              "rotateX(" +
              rotateX +
              "deg) scale(" +
              scale +
              ") translateY(" +
              panelY +
              "px)";
            if (heroGlow) heroGlow.style.opacity = glowOpacity;
          }

          if (showcaseSection && showcaseTrack && showcaseProgressBar) {
            var scTop = showcaseSection.offsetTop;
            var scHeight = showcaseSection.offsetHeight;
            var scRange = scHeight - vh;
            var scTarget =
              scRange > 0 ? clamp((scrollY - scTop) / scRange, 0, 1) : 0;
            smoothShowcase += (scTarget - smoothShowcase) * 0.09;
            if (Math.abs(smoothShowcase - scTarget) < 0.0005)
              smoothShowcase = scTarget;

            var vw = window.innerWidth / 100;
            var xStart = 4 * vw;
            var xEnd = -((slideCount - 1) * 80 - 4) * vw;
            var xPx = lerp(xStart, xEnd, smoothShowcase);
            showcaseTrack.style.transform = "translateX(" + xPx + "px)";
            showcaseProgressBar.style.width = smoothShowcase * 100 + "%";
          }

          if (channelsSection && cube) {
            var chTop = channelsSection.offsetTop;
            var chHeight = channelsSection.offsetHeight;
            var chStart = chTop - vh;
            var chTotalRange = chHeight + vh;
            var chProgress =
              chTotalRange > 0
                ? clamp((scrollY - chStart) / chTotalRange, 0, 1)
                : 0;
            var cubeRotY = lerp(-40, 320, chProgress);
            var cubeRotX = lerp(18, -18, chProgress);
            cube.style.transform =
              "rotateY(" + cubeRotY + "deg) rotateX(" + cubeRotX + "deg)";
          }

          requestAnimationFrame(raf);
        }

        if (reduceMotion) {
          if (heroCopy) heroCopy.style.opacity = "1";
          if (heroPanel) heroPanel.style.transform = "none";
          if (showcaseTrack) showcaseTrack.style.transform = "none";
          if (cube) cube.style.transform = "rotateY(-40deg) rotateX(18deg)";
          window.addEventListener(
            "scroll",
            function () {
              var scrollY = window.scrollY || window.pageYOffset;
              if (navEl) {
                if (scrollY > 160) navEl.classList.add("scrolled");
                else navEl.classList.remove("scrolled");
              }
              var total =
                document.documentElement.scrollHeight - window.innerHeight;
              if (scrollBar) {
                scrollBar.style.transform =
                  "scaleX(" +
                  (total > 0 ? clamp(scrollY / total, 0, 1) : 0) +
                  ")";
              }
            },
            { passive: true },
          );
        } else {
          requestAnimationFrame(raf);
        }

       
      })();
    </script>
  </body>
</html>
