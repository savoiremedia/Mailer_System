<?php
function build_email_html(string $body_html, string $logo_url): string {
    $year = date('Y');

    if (preg_match('/<(p|div|ul|ol|table|h[1-6])[\s>]/i', $body_html)) {
        $body_html = preg_replace('/<p[^>]*>\s*(<br\s*\/?>)?\s*<\/p>/i',
            '<p style="margin:0 0 14px 0;padding:0;line-height:1.75;font-size:1px;">&nbsp;</p>', $body_html);
        $body_html = preg_replace('/<p(?![^>]*font-size:1px)([^>]*)>/i',
            '<p$1 style="margin:0 0 4px 0;padding:0;line-height:1.75;">', $body_html);
    }

    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 0; color: #1e293b; }
        table, td { border-collapse: collapse; }
        .wrapper { width: 100%; background-color: #f4f6f9; padding: 30px 0; }
        .main { background-color: #ffffff; margin: 0 auto; width: 100%; max-width: 600px; }
        .header-banner { background-color: #e8f0fe; padding: 28px 40px; text-align: left; border-bottom: 2px solid #c7d2fe; }
        .content { padding: 36px 40px 28px; font-size: 15px; line-height: 1.75; color: #1e293b; }
        .content p { margin: 0 0 4px 0; line-height: 1.75; }
        .regards-wrap { margin-top: 24px; padding-top: 16px; border-top: 1px solid #f1f5f9; font-size: 14px; line-height: 1.8; }
        .footer-table { background-color: #f8fafc; padding: 28px 40px 20px; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; text-align: center; }
        @media only screen and (max-width: 480px) {
            .header-banner { padding: 20px; }
            .content { padding: 24px 20px; }
            .footer-table { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <table class="main" align="center" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td class="header-banner">
                    ' . (!empty($logo_url) ? '<img src="' . htmlspecialchars($logo_url) . '" alt="AADi" style="height:auto;max-height:70px;width:auto;max-width:180px;object-fit:contain;">' : '<span style="font-size:22px;font-weight:700;color:#1e293b;">AADi</span>') . '
                </td>
            </tr>
            <tr>
                <td class="content">
                    ' . $body_html . '
                </td>
            </tr>
            <tr>
                <td class="footer-table">
                    &copy; ' . $year . ' AADi. All rights reserved.<br>
                    <span style="font-size:11px;color:#94a3b8;">Association of Aesthetic Doctors of India</span>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>';
}
