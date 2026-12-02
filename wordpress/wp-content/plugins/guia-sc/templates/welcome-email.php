<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sua conta no Guia de São Carlos</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f0ff;color:#191637;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f3f0ff" style="background-color:#f3f0ff;">
    <tr><td align="center" style="padding:32px 12px;">
        <!--[if mso]><table role="presentation" width="560" cellspacing="0" cellpadding="0" border="0" align="center"><tr><td><![endif]-->
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="max-width:560px;background-color:#ffffff;border:1px solid #e8e4f1;border-radius:20px;">
            <tr><td bgcolor="#24204d" style="padding:28px 24px;background-color:#24204d;border-radius:19px 19px 0 0;word-break:break-word;">
                <p style="margin:0 0 16px;font-size:15px;line-height:22px;font-weight:bold;color:#ded7ff;">Guia de São Carlos</p>
                <h1 style="margin:0;font-size:30px;line-height:36px;letter-spacing:-0.7px;color:#ffffff;">Sua conta está pronta!</h1>
            </td></tr>
            <tr><td style="padding:28px 24px 26px;word-break:break-word;">
                <p style="margin:0 0 8px;font-size:18px;line-height:26px;font-weight:bold;color:#191637;"><?php echo esc_html($greeting); ?></p>
                <p style="margin:0 0 24px;font-size:16px;line-height:25px;color:#48425f;"><?php echo esc_html($intro); ?></p>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#efe9ff" style="margin:0 0 24px;background-color:#efe9ff;border-radius:12px;">
                    <tr><td style="padding:16px;border-left:4px solid #573bd5;border-radius:12px;">
                        <h2 style="margin:0 0 5px;font-size:20px;line-height:26px;color:#24204d;"><?php echo esc_html($launch_title); ?></h2>
                        <p style="margin:0;font-size:14px;line-height:21px;color:#48425f;"><?php echo esc_html($launch_note); ?></p>
                    </td></tr>
                </table>
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 28px;">
                    <tr><td bgcolor="#452ab8" style="border-radius:10px;background-color:#452ab8;mso-padding-alt:14px 20px;">
                        <a href="<?php echo esc_url($panel_url); ?>" style="display:inline-block;padding:14px 20px;font-size:16px;line-height:22px;color:#ffffff;font-weight:bold;text-decoration:none;mso-padding-alt:0;">Abrir meu painel</a>
                    </td></tr>
                </table>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f3f0ff" style="background-color:#f3f0ff;border-radius:12px;">
                    <tr><td style="padding:18px 16px 4px;">
                        <h2 style="margin:0;font-size:16px;line-height:23px;color:#24204d;">Próximos passos</h2>
                    </td></tr>
                    <?php foreach ($steps as $title => $description) : ?>
                        <tr><td style="padding:8px 16px 12px;">
                            <p style="margin:0 0 4px;font-size:15px;line-height:22px;font-weight:bold;color:#191637;"><?php echo esc_html($title); ?></p>
                            <p style="margin:0;font-size:14px;line-height:21px;color:#48425f;"><?php echo esc_html($description); ?></p>
                        </td></tr>
                    <?php endforeach; ?>
                </table>
            </td></tr>
            <tr><td style="padding:16px 24px;border-top:1px solid #e8e4f1;">
                <p style="margin:0;font-size:13px;line-height:20px;color:#605a74;">Equipe do Guia de São Carlos</p>
            </td></tr>
        </table>
        <!--[if mso]></td></tr></table><![endif]-->
    </td></tr>
</table>
</body>
</html>
