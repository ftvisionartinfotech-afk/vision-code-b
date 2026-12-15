<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Data Deletion | Vision Code-B</title>
    <meta name="description" content="How to request deletion of your Vision Code-B account and the data linked to it, including data from connected Facebook, Instagram, YouTube, LinkedIn and Google accounts."/>
    <link rel="shortcut icon" type="image/x-icon" href="assets/favicon.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Space+Grotesk:wght@500;700&display=swap"
      rel="stylesheet"
    />
    <style>
      :root {
        --radius: 1rem;
        --bg: #ffffff;
        --panel: #f3fdfe;
        --panel-strong: #e3f8fb;
        --foreground: #07262c;
        --muted: #5c8181;
        --border: rgba(6, 162, 149, 0.16);
        --border-strong: rgba(6, 162, 162, 0.3);
        --aqua-deep: #3fa19d;
        --aqua-ink: #023238;
        --gradient-glow: linear-gradient(135deg, #80d6d649, #c7ece6);
        --font-display: "Space Grotesk", sans-serif;
        --font-sans: "DM Sans", sans-serif;
      }
      * { box-sizing: border-box; }
      body {
        margin: 0;
        background: var(--bg);
        color: var(--foreground);
        font-family: var(--font-sans);
        line-height: 1.6;
      }
      header.nav {
        position: sticky;
        top: 0;
        z-index: 50;
        background-color: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        border-bottom: 1px solid var(--border);
      }
      nav.nav-inner {
        margin-inline: auto;
        max-width: 80rem;
        height: 4.5rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding-inline: 1.5rem;
      }
      .brand img { height: 40px; width: auto; }
      .nav-links { display: flex; align-items: center; gap: 1.5rem; list-style: none; margin: 0; padding: 0; }
      .nav-links a { color: var(--foreground); font-weight: 500; text-decoration: none; font-size: 1rem; }
      .nav-links a:hover { color: var(--aqua-deep); }
      
      main.container {
        max-width: 65rem;
        margin-inline: auto;
        padding: 4rem 1.5rem 6rem;
      }
      h1 {
        font-family: var(--font-display);
        font-size: 2.75rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        margin: 0 0 0.5rem;
        color: var(--aqua-ink);
      }
      p.updated {
        color: var(--muted);
        font-size: 0.9rem;
        margin-bottom: 1rem;
      }
      h2 {
        font-family: var(--font-display);
        font-size: 1.5rem;
        font-weight: 700;
        margin-top: 2.25rem;
        margin-bottom: 0.75rem;
        color: var(--foreground);
        border-bottom: 1px solid var(--border);
        padding-bottom: 0.4rem;
      }
      p, li {
        color: #2c4448;
        font-size: 1rem;
        margin-bottom: 1rem;
      }
      ul { padding-left: 1.5rem; margin-bottom: 1.5rem; }
      .highlight-box {
        background: var(--panel);
        border: 1px solid var(--border-strong);
        border-radius: var(--radius);
        padding: 1.5rem;
        margin-block: 2rem;
      }
      footer {
        border-top: 1px solid var(--border);
        padding-block: 2.5rem;
        text-align: center;
        color: var(--muted);
        font-size: 0.9rem;
      }
      footer a { color: var(--aqua-deep); text-decoration: none; font-weight: 600; }
    </style>
  </head>
  <body>
    <header class="nav">
      <nav class="nav-inner">
        <a href="index.php" class="brand">
          <img src="./assets/vision_code_b1_white.webp" alt="Vision Code-B Logo" />
        </a>
        <ul class="nav-links">
          <li><a href="index.php">Home</a></li>
        </ul>
      </nav>
    </header>

    <main class="container">
      <h1>Data Deletion</h1>
      <p class="updated">Last updated: October, 2026</p>

      <div class="highlight-box">
        At Vision Code-B (by Vision Art Infotech) you’re in charge of your data. This is where we guide you through the process of deleting your Vision Code-B account, removing your social & Google accounts, and having our stored data about you deleted.
      </div>

      <h2>1. Disconnect a connected platform (Self-Service)</h2>
      <p>You can remove any connected platform yourself at any time, without contacting us:</p>
      <ol>
        <li>Log in to your Vision Code-B dashboard.</li>
        <li>Open the Connections page</li>
        <li>Click Disconnect next to Facebook, Instagram, YouTube, LinkedIn, Google Business Profile or Google Search Console</li>
      </ol>
      <p>Once disconnected, the following will be deleted from our servers: the saved access and refresh tokens, the connection details, and any post and analytics data which has been saved from this platform. Published posts remain on this platform unless they are removed from the platform itself.</p>

      <h2>2. Delete your account and all data (By Email)</h2>
      <p>For the removal of your Vision Code-B account along with all information associated with the account, you should write an email to <a href="mailto:info@visioncodeb.com?subject=Data%20Deletion%20Request">info@visioncodeb.com</a> with the subject "Data Deletion Request" from the email associated with your account. Please provide:</p>
      <ul>
        <li>The email address registered on your Vision Code-B account</li>
        <li>Your name and business / website name</li>
        <li>Whether you want full account deletion or only specific data (for example, one platform’s data, posts, or analytics)</li>
      </ul>
      <p>We may ask you to confirm your identity before processing the request, to make sure nobody else can delete your data.</p>

      <h2>3. What we delete</h2>
      <ul>
        <li><strong>Account information:</strong> your email address, hashed password, role and business association, and last-login details.</li>
        <li><strong>Platform connections and tokens:</strong> encrypted access and refresh tokens and connection records for Facebook, Instagram, YouTube, LinkedIn, Google Business Profile and Google Search Console, including the stored page, channel, account or location identifiers.</li>
        <li><strong>Content and history:</strong> posts, drafts, scheduled posts, blog content, publishing history and cached copies of posts from your connected platforms.</li>
        <li><strong>Uploaded media:</strong> images and videos you uploaded for posts or blogs, including any copies still on our server.</li>
        <li><strong>Analytics data:</strong> cached analytics and performance metrics (reach, impressions, views, likes, comments, clicks and similar) and Search Console data.</li>
        <li><strong>Security data:</strong> password reset tokens, login attempt records and active single sign-on sessions linked to your account.</li>
      </ul>

      <h2>4. What we may keep</h2>
      <ul>
        <li>The documents we must maintain by law, such as invoices and tax papers, up to the time period stipulated by the law.</li>
        <li>Fundamental security and error logging that does not include your password or token, which is maintained for a limited time and deleted.</li>
        <li>Overwriting database backups during the normal cycle for backup. The deleted information will not be restored for use.</li>
      </ul>

      <h2>5. Timeline</h2>
      <p>We confirm your request by email within 7 days and complete deletion within 30 days of verifying your identity. You will receive an email once it is done.</p>

      <h2>6. Facebook / Meta data deletion requests</h2>
      <p>In case you logged in or connected using Facebook or Instagram accounts, you have the option to request us to erase any information collected from Meta by referring to the email process outlined in section 2 and stating “Facebook” or “Instagram” in your email. We will then erase any Meta tokens, pages and Instagram account identifiers and cached Meta data associated with you.</p>

      <h2>7. Contact</h2>
      <p>Questions about deleting your data? <br> Contact <a href="https://visionartinfotech.com/" target="_blank" rel="noopener">Vision Art Infotech</a> &mdash; <a href="mailto:info@visioncodeb.com">info@visioncodeb.com</a> &mdash; <strong>S G Highway, Ahmedabad-382 470, Gujarat, India.</strong></p>
    </main>

    <footer>
      <p>&copy; 2026 <a href="https://visioncodeb.com/" target="_blank">Vision Code - B</a>. All rights reserved.</p>
    </footer>
  </body>
</html>
