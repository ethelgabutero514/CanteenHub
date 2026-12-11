@props(['url'])
@php
    // Public URL from .env if set, otherwise the logo embedded by AppServiceProvider (cid)
    $logo = config('app.mail_logo') ?: 'cid:canteenhub-logo';
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" style="display: block; text-decoration: none;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width: 100%;">
<tr>
{{-- Left foods --}}
<td width="25%" align="left" valign="middle" style="width: 25%; padding-left: 8px;">
<img src="cid:mail-burger" width="52" height="52" alt="" style="display: block; border: 0; width: 52px; height: 52px; margin-bottom: 14px;">
<img src="cid:mail-cup" width="44" height="44" alt="" style="display: block; border: 0; width: 44px; height: 44px; margin-left: 30px;">
</td>

{{-- Logo + brand --}}
<td width="50%" align="center" valign="middle" style="width: 50%;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin: 0 auto;">
<tr>
<td style="padding-right: 14px; vertical-align: middle;">
<img src="{{ $logo }}" width="56" height="56" alt="CanteenHub" style="display: block; border: 0; width: 56px; height: 56px; border-radius: 16px; background-color: #ffffff;">
</td>
<td style="vertical-align: middle;"><span class="brand">{!! $slot !!}</span></td>
</tr>
</table>
</td>

{{-- Right foods --}}
<td width="25%" align="right" valign="middle" style="width: 25%; padding-right: 8px;">
<img src="cid:mail-fries" width="50" height="50" alt="" style="display: block; border: 0; width: 50px; height: 50px; margin-bottom: 14px; margin-left: auto;">
<img src="cid:mail-burger" width="40" height="40" alt="" style="display: block; border: 0; width: 40px; height: 40px; margin-left: auto; margin-right: 30px;">
</td>
</tr>
</table>
</a>
</td>
</tr>