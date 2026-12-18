<h1 style="margin:0 0 18px;color:#12264d;font-size:25px;line-height:1.25">Reset your password</h1>
<p style="margin:0 0 16px">We received a request to reset the password for your account.</p>
<p style="margin:0 0 24px">Choose a new password using the button below. This link expires in 60 minutes and can only be used once.</p>
<p style="margin:26px 0"><a href="{{ $resetUrl }}" style="display:inline-block;background:{{ $accentColor }};color:#102044;text-decoration:none;font-weight:bold;padding:13px 22px;border-radius:6px">Choose a new password</a></p>
<p style="margin:0 0 8px;color:#52627e;font-size:14px">If the button does not work, copy this link into your browser:</p>
<p style="margin:0 0 20px;overflow-wrap:anywhere;font-size:13px"><a href="{{ $resetUrl }}" style="color:#0754e8;overflow-wrap:anywhere">{{ $resetUrl }}</a></p>
<p style="margin:0;color:#52627e;font-size:14px">If you did not request this change, you can ignore this message. Your password will not change unless the link is used.</p>
