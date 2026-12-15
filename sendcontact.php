<?php

// ---------------------------------------------------------
// Request Method Check
// ---------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php#contact-workspace-card');
    exit;
}


// ---------------------------------------------------------
// Recipient Email Configuration
// ---------------------------------------------------------

$email_to = 'ft.visionartinfotech@gmail.com';

$email_subject = 'New Workspace Inquiry - Vision Code-B';


// ---------------------------------------------------------
// Get & Sanitize Form Data
// ---------------------------------------------------------

$fname   = trim($_POST['fname'] ?? '');
$email   = trim($_POST['email'] ?? '');
$phone   = trim($_POST['phone'] ?? '');
$company = trim($_POST['company'] ?? '');
$message = trim($_POST['message'] ?? '');


// ---------------------------------------------------------
// Validation
// ---------------------------------------------------------

$errors = [];

if ($fname === '') {
    $errors[] = 'Please enter your full name.';
}

if ($email === '') {
    $errors[] = 'Please enter your email address.';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Please enter a valid email address.';
}

if ($phone === '') {
    $errors[] = 'Please enter your phone number.';
}

if ($company === '') {
    $errors[] = 'Please enter your company or workspace name.';
}


// ---------------------------------------------------------
// Show Validation Error
// ---------------------------------------------------------

if (!empty($errors)) {

    $error_message = implode('<br>', $errors);

    ?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>Submission Error | Vision Code-B</title>

        <link rel="stylesheet" href="css/bootstrap.min.css">
        <link rel="stylesheet" href="css/all.min.css">
        <link rel="stylesheet" href="css/custom.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    </head>

    <body>

        <section style="
            display:flex;
            align-items:center;
            justify-content:center;
            padding:30px;
            background:#f3fdfe;
        ">

            <div style="
                width:100%;
                max-width:600px;
                background:#ffffff;
                padding:50px 35px;
                border-radius:20px;
                text-align:center;
                box-shadow:0 20px 60px rgba(7,38,44,0.12);
            ">

                <div style="
                    width:80px;
                    height:80px;
                    margin:0 auto 25px;
                    border-radius:50%;
                    background:rgba(220,53,69,0.1);
                    color:#dc3545;
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    font-size:35px;
                ">
                    <i class="fa-solid fa-circle-exclamation"></i>
                </div>

                <h2 style="
                    color:#07262c;
                    margin-bottom:15px;
                ">
                    Submission Issue
                </h2>

                <p style="
                    color:#2f4b4b;
                    line-height:1.7;
                    margin-bottom:30px;
                ">
                    <?php echo $error_message; ?>
                </p>

                <a
                    href="javascript:history.back()"
                    style="display:inline-block;padding:12px 25px;border-radius:50px;
                        background:linear-gradient(135deg,#3fa19d,#023238);color:#ffffff;
                        text-decoration:none;
                        font-weight:600;
                    ">
                    <i class="fa-solid fa-arrow-left"></i>
                    Go Back & Try Again
                </a>

            </div>

        </section>

    </body>
    </html>

    <?php
    exit;
}


// ---------------------------------------------------------
// Prepare Safe Values for Email
// ---------------------------------------------------------

$safe_fname   = htmlspecialchars($fname, ENT_QUOTES, 'UTF-8');
$safe_email   = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$safe_phone   = htmlspecialchars($phone, ENT_QUOTES, 'UTF-8');
$safe_company = htmlspecialchars($company, ENT_QUOTES, 'UTF-8');

$safe_message = htmlspecialchars(
    $message !== '' ? $message : 'Not Provided',
    ENT_QUOTES,
    'UTF-8'
);

$safe_message = nl2br($safe_message);


// ---------------------------------------------------------
// Prepare HTML Email
// ---------------------------------------------------------

$htmlContent = '
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>New Workspace Inquiry</title>
</head>

<body style="margin:0;padding:30px;background:#f4f8f9;font-family:Arial, Helvetica, sans-serif;color:#1e293b;">

    <div style="max-width:700px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dbe5e8;">

        <div style="background:#023238;padding:25px 30px;color:#ffffff;">
            <h2 style="margin:0;font-size:24px;">
                New Workspace Inquiry
            </h2>

            <p style="margin:8px 0 0;color:#c7ece6;font-size:14px;">
                Vision Code-B Website
            </p>
        </div>


        <div style="padding:30px;">

            <table width="100%" cellpadding="12" cellspacing="0" style="border-collapse:collapse;font-size:15px;">
                <tr>
                    <td width="35%"
                        style="background:#f3fdfe;border:1px solid #dbe5e8;font-weight:bold;">
                        Full Name
                    </td>

                    <td style="border:1px solid #dbe5e8;">
                        ' . $safe_fname . '
                    </td>
                </tr>


                <tr>
                    <td style="background:#f3fdfe;border:1px solid #dbe5e8;font-weight:bold;">
                        Email Address
                    </td>

                    <td style="border:1px solid #dbe5e8;">
                        ' . $safe_email . '
                    </td>
                </tr>


                <tr>
                    <td style="background:#f3fdfe; border:1px solid #dbe5e8;font-weight:bold;">
                        Phone Number
                    </td>

                    <td style="border:1px solid #dbe5e8;">
                        ' . $safe_phone . '
                    </td>
                </tr>


                <tr>
                    <td style="background:#f3fdfe;border:1px solid #dbe5e8;font-weight:bold;">
                        Company / Workspace
                    </td>

                    <td style="border:1px solid #dbe5e8;">
                        ' . $safe_company . '
                    </td>
                </tr>


                <tr>
                    <td style="background:#f3fdfe;:1px solid #dbe5e8;font-weight:bold;vertical-align:top;">
                        Requirements
                    </td>

                    <td style="border:1px solid #dbe5e8;">
                        ' . $safe_message . '
                    </td>
                </tr>

            </table>


            <div style="margin-top:25px;
                padding-top:20px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
                <p style="margin:4px 0;">
                    Submitted from the Vision Code-B website.
                </p>

                <p style="margin:4px 0;">
                    Date:
                    ' . date('d-m-Y h:i:s A') . '
                </p>

                <p style="margin:4px 0;">
                    IP Address:
                    ' . htmlspecialchars($_SERVER['REMOTE_ADDR'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') . '
                </p>
            </div>

        </div>

    </div>

</body>
</html>';


// ---------------------------------------------------------
// Email Headers
// ---------------------------------------------------------

$headers  = "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: text/html; charset=UTF-8\r\n";

$headers .= "From: Vision Code-B Website <no-reply@visionaryledgerpvtltd.com>\r\n";

$headers .= "Reply-To: " . $email . "\r\n";


// ---------------------------------------------------------
// Send Email
// ---------------------------------------------------------

$mail_sent = mail($email_to,$email_subject,$htmlContent,$headers);


// ---------------------------------------------------------
// Check Mail Result
// ---------------------------------------------------------

if (!$mail_sent) {

?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>Email Error | Vision Code-B</title>

        <link rel="stylesheet" href="css/bootstrap.min.css">
        <link rel="stylesheet" href="css/all.min.css">
        <link rel="stylesheet" href="css/custom.css">
    </head>

    <body>

        <section style="display:flex;align-items:center;justify-content:center;padding:30px;background:#f3fdfe;">

            <div style="width:100%;max-width:600px;background:#ffffff;padding:50px 35px;border-radius:20px;text-align:center;box-shadow:0 20px 60px rgba(7,38,44,0.12);">

                <div style="width:80px;height:80px;margin:0 auto 25px;border-radius:50%;background:rgba(220,53,69,0.1);color:#dc3545;display:flex;align-items:center;justify-content:center;font-size:35px;">
                    <i class="fa-solid fa-envelope-circle-exclamation"></i>
                </div>

                <h2 style="color:#07262c;margin-bottom:15px;">
                    Unable to Send Inquiry
                </h2>

                <p style="color:#2f4b4b;line-height:1.7;margin-bottom:30px;">
                    We could not send your inquiry at the moment.
                    Please try again later.
                </p>

                <a href="javascript:history.back()" style="display:inline-block;padding:12px 25px;border-radius:50px;background:linear-gradient(135deg,#3fa19d,#023238);color:#ffffff;text-decoration:none;font-weight:600;">
                    <i class="fa-solid fa-arrow-left"></i>
                    Try Again
                </a>

            </div>

        </section>

    </body>
    </html>

    <?php
    exit;
}


// ---------------------------------------------------------
// Success Page
// ---------------------------------------------------------

$name = htmlspecialchars($fname, ENT_QUOTES, 'UTF-8');

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thank You | Vision Code-B</title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/all.min.css">
    <link rel="stylesheet" href="css/custom.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">

</head>

<body>

<section style="display:flex;align-items:center;justify-content:center;padding:30px;background:#f3fdfe;">

    <div style="width:100%;max-width:650px;background:#ffffff;padding:55px 40px;border-radius:20px;text-align:center;box-shadow:0 20px 60px rgba(7,38,44,0.12);">

        <div style=" width:90px;height:90px;margin:0 auto 25px; border-radius:50%;background:rgba(63,157,120,0.12);color:#3f9d78;display:flex;align-items:center;justify-content:center;font-size:42px;">
           <i class="fa-solid fa-circle-check"></i>
        </div>
        <h2 style="color:#07262c; margin-bottom:15px;">
            Thank You, <?php echo $name; ?>!
        </h2>

        <p style="color:#2f4b4b;font-size:16px;line-height:1.7;margin-bottom:30px;">
            Your workspace inquiry has been successfully submitted.
            Our team at <strong>Vision Art Infotech</strong> will
            review your request and get back to you shortly.
        </p>

        <a href="index.php" style="display:inline-block;padding:13px 28px;border-radius:50px;background:linear-gradient(135deg,#3fa19d,#023238);color:#ffffff;text-decoration:none;font-weight:600;">
            <i class="fa-solid fa-house"></i>
            Return to Home
        </a>

    </div>

</section>

</body>
</html>