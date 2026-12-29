<?php

namespace App\Features\Tracking\Support;

class ConcertFamilyHandoverContent
{
    public const SUBJECT = '{{ studio_name }} concert videos are released - information for families';

    public const BODY = <<<'BODY'
Hi {{ contact_name }},

All concerts from your review email have now been released. Please copy the message below and send it to your participating dancers and families. Keep the video access codes within your studio community.

---

**Your {{ studio_name }} concert videos are ready!**

Your concert videos are included in your studio's concert video service. You do not need to buy them again.

**Concerts, access codes and deadlines**

{{ concert_details }}

**Sign in and add your concert videos**

1. [Open DancePro My Media]({{ media_url }}). Sign in to your existing DancePro account, or create an account, verify your email and complete the account setup.
2. If your studio is not already saved and verified, add **{{ studio_name }}** under **My Profile > My Studios**, using the studio's photo gallery access code. This is different from the video access code above. Ask your studio if you need the studio gallery code.
3. In **My Media**, open **Add media > Stream & download Concert videos**. Select the concert year listed above and enter the matching **video access code**. Repeat for any different codes or years.
4. The concert videos are saved to **My Media > My Gallery**. Open the concert album and choose **Stream & download this video**. Use the same account to return on another device.

**Stream your concert**

Choose a video in the concert playlist and press Play. Streaming needs an internet connection and is available only until the streaming deadline above. You can use supported casting or screen mirroring to watch on your television; availability depends on your device and TV.

**Download and keep your videos**

Use the download icon beside each video, or **Download all** in the download manager. Concerts may contain several separate video files, including studio videos and slideshows; Download all requests these files individually, not as one ZIP file. Allow multiple downloads if your browser asks. If a file is missing, use its individual download link.

We recommend a computer for downloading the complete concert. Check that every file has finished downloading and plays correctly, then keep a backup on another drive. Files may be large; use a reliable connection and enough free space. Phone and tablet downloads are saved according to your device and browser, so check Downloads or Files.

Save your own copies **before the download deadline**. Saved files remain yours to watch after online access ends. Adding a concert later does not extend its deadlines. Streaming and downloading have different end dates; use the exact dates above.

**Share with family**

{{ family_sharing }}

Please use the videos for personal and family viewing. Keep codes and invitation links private, and do not post the concert files or access codes publicly.

**Concert photographs**

Don't forget to view and order your concert photographs when the studio gallery is released. In **My Media**, choose **View & order Concert photos** and open your studio gallery. Photo purchases are separate from your included concert videos; current prices are shown in the gallery.

For help with your account, access or downloads, open **Help** in My Media. If you need your studio gallery or video access code, contact your studio.

Enjoy your concert!
DancePro Photography & Video
BODY;
}
