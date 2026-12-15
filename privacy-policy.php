<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Privacy Policy | Vision Code-B</title>
    <meta name="description" content="Privacy Policy for Vision Code-B social media management dashboard by Vision Art Infotech."/>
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
      <h1>Privacy Policy</h1>
      <p class="updated">Last updated: October, 2026</p>

      <div class="highlight-box">
        This Privacy Policy describes how Vision Code-B ("we", "us", "the Platform", "Vision Code-B", powered by Vision Art Infotech) collects, uses, stores and protects information when agencies, staff and clients use our dashboard to manage social media accounts, website blog publishing, Google Business Profile posts , and SEO/search performance data on behalf of their brands.
        <br>
        This policy is specific to the Vision Code-B platform and its real features , such as account login, platform connections (Facebook, Instagram, YouTube, LinkedIn, Google Business Profile, Google Search Console, Website Blog), post scheduling, analytics, and admin tools.
      </div>

      <h2>1. Users Covered by This Privacy Policy</h2>
      <ul>
        <li><strong>Agency Users (Admin/Staff):</strong> Vision Art Infotech employes operating Vision Code-B. They access the system to support one or more client accounts.</li>
        <li><strong>Client Users:</strong> Business owners/staff who login to see/manage their own brand’s connected accounts and website blog.</li>
        <li><strong>Connected Platform End Users:</strong> End users who engage with a client’s social pages or blog posts – their comments may be processed thru our system as described in Section 3.</li>
      </ul>

      <h2>2. Information We Collect</h2>
      <h3>2.1 Account Information (collected directly from you)</h3>
      <ul>
        <li><strong>Login credentials:</strong> The email address and password of each Admin, Staff or Client user.</li>
        <li><strong>Role & client association:</strong> Your role (Client, Staff or Admin) and, for Client users, the business account you are associated with.</li>
        <li><strong>Login activity:</strong> Timestamp of your last login, Phone no. and IP address + email logged on each login attempt (used for security/rate-limiting only, e.g. blocking repeated failed logins).</li>
        <li><strong>Password reset data:</strong> A temporary reset token with an expiration date if you request to reset your password.</li>
      </ul>

      <h3>2.2 Connected Platform Data (via OAuth / API Connection)</h3>
      <p>When you connect a social account, Google account, or your website blog through Vision Code-B, we receive and store:</p>
      <ul>
        <li><strong>Access & refresh tokens:</strong> Authorisation tokens from Facebook, Instagram, YouTube, LinkedIn and Google (Business Profile & Search Console) – used only to act on your behalf on that platform (e.g. publish a post, read review data).</li>
        <li><strong>Website blog connection details:</strong> A secure connection key/credential to your website’s blog that is only used to publish or update blog posts you create in the dashboard.</li>
        <li><strong>Connected account identifiers:</strong> The platform account ID /site URL you connected and the connection status (connected, expired, disconnected).</li>
        <li><strong>Google Business Profile account:</strong> When you connect Google Business Profile, you grant the “business.manage” permission. We use it only to list the Business Profile accounts and locations you manage, publish and delete posts for the location you connect. We store the account/location identifier and business name of that location. Where you add a photo to a Google Business Profile post, it is made available to Google through a publicly accessible link so that Google can retrieve and display it.</li>
        <li><strong>Content you create:</strong> Post text, titles and any uploaded images/videos you create within the platform to be published to connected social accounts or your website blog.</li>
        <li><strong>Publish results:</strong> Logs of each publish attempt (status code, response, success/failure) so you can see if a post or blog article went out successfully.</li>
      </ul>

      <h3>2.3 Data From Third-Party Platforms (received back)</h3>
      <ul>
        <li><strong>Performance analytics:</strong> Reach, likes, followers, views and other engagement metrics from your connected social accounts.</li>
        <li><strong>Search performance data:</strong> Clicks, impressions and query/keyword data from Google Search Console.</li>
        <li><strong>Google Business Profile post data:</strong> list of your recent Google Business Profile posts (post text, publish date, image link and Google’s post identifier), retrieved through the Google Business Profile APIs and displayed in our My Posts sections. We do not read, store or display customer reviews, reviewer names or ratings from Google Business Profile, and we do not reply to reviews on your behalf.</li>
        <li><strong>Webhook events:</strong> The raw event data we get from connected platforms (e.g. post was liked/commented on) to keep your dashboard up to date.</li>
      </ul>

      <h3>2.4 Technical & Usage Data</h3>
      <ul>
        <li><strong>Session data:</strong> Temporary session identities that are utilized to make sure that you are logged in securely.</li>
        <li><strong>Uploaded media:</strong> Images/videos you upload for posts or blog articles are temporarily stored on our server before being sent to the relevant platform, then automatically deleted after a retention period.</li>
        <li><strong>System/error logs:</strong> Application logs help in identifying the technical problems faced (do not intentionally add your passwords or complete tokens).</li>
      </ul>

      <h2>3. How We Use This Information</h2>
      <ul>
        <li>To let you log in securely and access only the client accounts your role permits.</li>
        <li>To publish, schedule and manage posts on your behalf across connected social platforms, Google Business Profile and your website blog.</li>
        <li>To show you analytics and SEO data (social engagement metrics, Google Search Console performance data) and your post history through the dashboard.</li>
        <li>To monitor and block any suspicious login activities such as continuous incorrect password entry from the same IP address.</li>
        <li>To run background maintenance: refreshing expiring platform connections, deleting temporary media files and monitoring system health.</li>
        <li>To provide customer support and troubleshoot issues you report, such as a failed post or a broken connection (see Section 8).</li>
        <li>To comply with legal obligations and to protect the security of our platform and users.</li>
      </ul>
       <h3>What we do not do:</h3>
      <ul>
        <li>We do not use your information, or data received from connected platforms, for advertising.</li>
        <li>We do not sell your data or share it with data brokers.</li>
        <li>We do not use data received from Google, Meta or LinkedIn to develop, improve or train AI/ML models.</li>
      </ul>

      <h2>4. Who We Share Information With</h2>
      <table border="1" cellpadding="8" cellspacing="0" style="border-collapse: collapse; width: 100%;">
        <thead>
          <tr style="background-color: #606060; color: white;">
            <th style="text-align: left; padding: 10px;">Permission</th>
            <th style="text-align: left; padding: 10px;">What It Lets Do</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><code>Meta (Facebook & Instagram)</code></td>
            <td>To publish posts and retrieve analytics for accounts you connect, via Facebook Graph API.</td>
          </tr>
          <tr>
            <td><code>Google (YouTube, Business Profile, Search Console)</code></td>
            <td>To publish content, manage Business Profile posts, and pull SEO/search data for accounts and sites you connect.</td>
          </tr>
          <tr>
            <td><code>LinkedIn</code></td>
            <td>To publish posts to a connected LinkedIn Company Page.</td>
          </tr>
          <tr>
            <td><code>Your website / blog CMS</code></td>
            <td>To publish or update blog articles you create in the dashboard, via a secure connection to your site.</td>
          </tr>
          <tr>
            <td><code>Hosting/server provider</code></td>
            <td>Our infrastructure provider stores the application, database, and encrypted tokens on our behalf.</td>
          </tr>
        </tbody>
      </table>

      <p>We do not share your login credentials, platform tokens, or client data with any other third party, advertiser, or data broker.</p>

      <h2>5. Data Storage & Security</h2>
      <ul>
        <li><strong>Encryption of tokens:</strong> Access and refresh tokens for each platform connected (including the blog you connect via website blog connection) are encrypted within our database – and are never stored in plain text format – getting decrypted at the time of actual publishing or fetching your data.</li>
        <li><strong>Access based on roles:</strong> Client users have access only to their respective account’s data; Staff and Admin access depends on their respective roles.</li>
        <li><strong>Temporary media:</strong> Uploaded media for posts is temporarily stored until published and then scheduled to be deleted.</li>
        <li><strong>Separation of systems:</strong> Credentials of each platform are managed by an internal component called “The Hub”; the dashboard where you sign in does not interact directly with Facebook/Google/your blog, and thus your tokens become less exposed.</li>
      </ul>
      <p>While we take reasonable technical measures to protect your data, no online system is 100% secure, and we cannot guarantee absolute security. We do not publish the specific encryption methods or key-management details of our systems, as doing so could itself create a security risk.</p>
     

      <h2>6. Data Retention</h2>
      <ul>
        <li>Your account details will be stored as long as you continue using your account.</li>
        <li>The posted content, blogs, publishing history, and analytics will be stored to provide you with a historical record in “My Posts” and “Analytics” until you or your agency asks to delete it.</li>
        <li>Google Business Profile post history and post identifiers are stored to maintain your history in “My Posts”.</li>
        <li>Temporary uploaded media files are deleted automatically after a short retention window.</li>
        <li>The login attempts will be stored as long as they are needed for security/rate-limiting purposes.</li>
        <li>If a platform or website blog connection is disconnected, the associated access credentials are invalidated and removed.</li>
      </ul>

      <h2>7. Your Rights & Choices</h2>
      <ul>
        <li><strong>Access & correction:</strong> You have the ability to view and modify your account information via the Settings, or you may contact us.</li>
        <li><strong>Disconnecting platforms:</strong> You can disconnect any connected social/Google account at any time from the Accounts/Connections page, which revokes our access to that platform.</li>
        <li><strong>Google Business Profile:</strong> Disconnecting Google Business Profile from the Accounts/Connections page deletes the stored tokens and connection, and the cached post data for that platform, from our systems. You can also revoke access at any time from your Google Account permissions page (myaccount.google.com/permissions). Posts already published to your Google Business Profile remain there until deleted from the dashboard or from Google.</li>
        <li><strong>Deletion:</strong> You may ask for the deletion of your account and the related information by contacting us at <a href="mailto:info@visioncodeb.com">info@visioncodeb.com</a>.</li>
        <li><strong>Password:</strong> You may update your password at any time through your account settings. If you need to reset your password, please contact us for assistance.</li>
      </ul>


      <h2>8. Admin Access to Client Accounts</h2>
      <p>Authorized personnel of Vision Art Infotech (the service provider) may access connected client account information solely for purposes such as providing, managing, supporting, and maintaining the service — for example, troubleshooting a failed post, restoring a broken platform connection, or responding to a support request. Such access is limited to what's necessary for these purposes and is not used for any unrelated purpose.</p>

      <h2>9. Children's Privacy</h2>
      <p>Vision Code-B is a business tool intended for use by marketing agencies and their business clients. It is not directed at, and we do not knowingly collect data from, children under 18.</p>

     
      <h2>10. Changes to This Policy</h2>
      <p>We may update this Privacy Policy as the platform evolves (e.g. if new platforms are integrated). We'll update the “Last Updated” date above when changes are made, and material changes will be communicated to account admins.</p>


      <h2>11. Contact Us</h2>
      <p>  For any privacy questions, data access requests, or account deletion requests, contact:<a href="https://visionartinfotech.com/"> Vision Art Infotech</a> — <a href="mailto:info@visioncodeb.com"> info@visioncodeb.com</a> — <strong>S G Highway, Ahmedabad-382 470, gujarat, India.</strong></p>

    </main>

    

    <footer>
      <p>&copy; 2026 <a href="https://visioncodeb.com/" target="_blank">Vision Code - B</a>. All rights reserved.</p>
    </footer>
  </body>
</html>
