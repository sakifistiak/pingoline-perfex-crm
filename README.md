# PingoLine for Perfex CRM

Click-to-call, a browser phone, incoming call popups, call logs and call recordings inside [Perfex CRM](https://www.perfexcrm.com), connected to the [PingoLine](https://pingoline.com) cloud PBX and IP phone service in Bangladesh.

The module is free and has **no licence key**. It works while the CRM integration is active in your PingoLine package, and unlocks by itself when you turn it on.

Pricing and setup guide: [PingoLine for Perfex CRM](https://pingoline.com/services/perfex-crm-call-integration)

বাংলা গাইড, ছবিসহ: [Perfex CRM-এ ক্লিক-টু-কল সেটআপ](https://pingoline.com/blog/perfex-crm-click-to-call-module-setup-guide-bangladesh)

![Call logs, recordings and the incoming call popup](docs/call-logs.png)

## Features

- **Click-to-call** from leads, customers and any phone number link in the CRM
- **Browser phone** with mute, hold, transfer and hang up
- **Incoming call popup** with the matching lead or customer
- **Call logs** matched to leads and staff, with notes
- **Call recordings** played inside the CRM
- **Lead buttons** to confirm, hold or cancel a lead during the call
- Staff permissions for viewing calls, making calls and changing settings

## Requirements

- Perfex CRM 2.3.4 or newer (tested on 3.4.0)
- PHP 7.4 or newer with cURL
- HTTPS on the CRM, needed for the browser phone and webhooks
- A PingoLine account with the CRM integration active

## Install

1. Download [`pingoline.zip`](https://github.com/sakifistiak/pingoline-perfex-crm/releases/latest/download/pingoline.zip) from the [latest release](https://github.com/sakifistiak/pingoline-perfex-crm/releases/latest). The green "Code" button's zip has a different folder layout and will not install.
2. In Perfex open **Setup > Modules**, upload the zip and click **Activate**.
3. In PingoLine open **Developer**, click **Add CRM key** and enter your CRM address. The webhook address is filled in for you.
4. In Perfex open **PingoLine Calls > Settings & Extensions**. Paste the API key and the webhook secret, tick **Enable** and save.
5. Choose a PingoLine extension for each staff member. Add the SIP username and password for anyone who will use the browser phone.

![Connection settings and staff extensions](docs/settings.png)

Call logs sync when Perfex's cron job runs, so make sure it is set up.

## Upgrading from 1.0

Replace the `modules/pingoline` folder, then deactivate and activate the module once. Your call logs, notes and settings stay. Save each SIP password again to have it stored encrypted, and choose the lead statuses for the Confirm and Hold buttons.

## Common questions

**Do I need to buy a licence for the module?** No. You only need the CRM integration in your PingoLine package.

**What happens if the package ends?** Calling and popups stop. Saved call logs and notes stay in your CRM, and everything works again when you renew.

**Is my data safe?** API requests go only to the PingoLine address in your settings. SIP passwords are encrypted in your database, and webhooks without a valid signature are refused.

## বাংলা

Perfex CRM-এর ভেতর থেকেই এক ক্লিকে কল, কল এলে কাস্টমারের তথ্য, কল লগ আর রেকর্ডিং। মডিউলটি ফ্রি, কোনো লাইসেন্স কী লাগে না। আপনার PingoLine প্যাকেজে CRM ইন্টিগ্রেশন চালু থাকলেই কাজ করবে। শুরু করুন: [pingoline.com](https://pingoline.com)

## Third-party software

Includes [JsSIP](https://jssip.net) 3.10.0 (MIT License).
