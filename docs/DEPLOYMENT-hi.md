# MandiUpdate — Hostinger पर पब्लिश कैसे करें

यह गाइड शुरू से अंत तक क्रम में है। ऊपर से नीचे चलें।
(English version: [`DEPLOYMENT.md`](DEPLOYMENT.md))

**दो रास्ते हैं:**

- **रास्ता A — SSH के साथ** (Business/Cloud प्लान में आमतौर पर मिलता है) — आसान और तेज़।
- **रास्ता B — बिना SSH** (Single/Premium प्लान) — File Manager + phpMyAdmin + Cron से वही काम होता है।

दोनों में चरण 1–3 और 8–12 एक जैसे हैं; सिर्फ़ चरण 4–7 अलग हैं।

---

## चरण 1 — कोड सर्वर पर लाना

**रास्ता A (SSH):**

```bash
ssh uXXXXXXX@your-server-ip -p 65002
cd ~
git clone https://github.com/Skaler2015/MANDI-UPDATE.git mandiupdate
```

**रास्ता B (बिना SSH):** GitHub पर रिपॉज़िटरी खोलें → हरा **Code** बटन → **Download ZIP**।
hPanel → **Files → File Manager** → अपनी होम डायरेक्टरी में ZIP अपलोड करें → **Extract** करें →
फ़ोल्डर का नाम `mandiupdate` रखें।

> ⚠️ फ़ोल्डर `public_html` के **अंदर नहीं**, उसके **बगल में** होना चाहिए।
> सही: `/home/uXXXXXXX/mandiupdate` · `public_html` अलग रहेगा।

---

## चरण 2 — डेटाबेस बनाना

hPanel → **Databases → Management** → **Create new database**

- Database name, username, password — तीनों नोट कर लें
- पासवर्ड मज़बूत रखें

---

## चरण 3 — `.env` फ़ाइल भरना

`mandiupdate/.env.example` की कॉपी बनाकर उसका नाम `.env` रखें (File Manager में:
राइट-क्लिक → Copy → फिर Rename), और ये मान भरें:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://आपका-डोमेन.com

DB_HOST=localhost
DB_DATABASE=uXXXX_mandiupdate
DB_USERNAME=uXXXX_mandi
DB_PASSWORD=आपका-डेटाबेस-पासवर्ड

MANDI_API_KEY=data.gov.in-से-मिली-कुंजी
APP_KEY=64-अक्षर-की-रैंडम-स्ट्रिंग
CRON_SECRET=64-अक्षर-की-दूसरी-रैंडम-स्ट्रिंग

SESSION_SECURE_COOKIE=true
IMPORT_FREQUENCY_MINUTES=60
```

**API कुंजी:** [data.gov.in](https://data.gov.in) पर मुफ़्त रजिस्टर करें → My Account → API key।

**रैंडम स्ट्रिंग:** SSH हो तो `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`।
न हो तो कोई भी 64 अक्षरों की बेतरतीब स्ट्रिंग (अंग्रेज़ी अक्षर + अंक) चलेगी — बस अंदाज़ा
लगाने लायक न हो (नाम, जन्मतिथि, `12345` जैसी नहीं)।

**अनुमति:** File Manager में `.env` पर राइट-क्लिक → **Permissions** → `640` रखें।

---

## चरण 4–7 — रास्ता A (SSH के साथ)

```bash
cd ~/mandiupdate

php bin/migrate.php                                  # 4. डेटाबेस टेबल बनाएँ
php bin/create_admin.php "आपका नाम" you@example.com  # 5. एडमिन खाता (पासवर्ड पूछा जाएगा)
php bin/seed_hindi_names.php                         # 6. हिंदी नाम भरें

php bin/api_test.php --limit=5 --probe               # 7. API जाँच — सबसे ज़रूरी चरण
```

चरण 7 की रिपोर्ट ध्यान से पढ़ें (नीचे "API जाँच" देखें), फिर चरण 8 पर जाएँ।

---

## चरण 4–7 — रास्ता B (बिना SSH)

### 4. टेबल बनाना — phpMyAdmin से

hPanel → **Databases → phpMyAdmin** → अपना डेटाबेस चुनें → **Import** टैब →
फ़ाइल चुनें: `mandiupdate/database/schema.sql` → **Import**।

(यही फ़ाइल सारी टेबल बनाती है और माइग्रेशन को "लागू हो चुका" दर्ज भी कर देती है।)

### 5. एडमिन खाता — एक बार के Cron से

`.env` में अस्थायी रूप से जोड़ें:

```env
ADMIN_INITIAL_PASSWORD=कम-से-कम-12-अक्षर-का-मज़बूत-पासवर्ड
```

hPanel → **Advanced → Cron Jobs** → **Create** → Custom, समय अभी से 2 मिनट बाद:

```
/usr/bin/php /home/uXXXXXXX/mandiupdate/bin/create_admin.php "आपका नाम" you@example.com --password-env
```

चलने के बाद: यह cron job **हटा दें**, और `.env` से `ADMIN_INITIAL_PASSWORD` वाली लाइन
**मिटा दें** (खाता बन चुका है, अब सादा पासवर्ड फ़ाइल में रखने की ज़रूरत नहीं)।

### 6. हिंदी नाम — एक बार का Cron

```
/usr/bin/php /home/uXXXXXXX/mandiupdate/bin/seed_hindi_names.php
```

चलने के बाद यह job भी हटा दें।

### 7. API जाँच

लॉगिन के बाद ब्राउज़र में: **`https://आपका-डोमेन.com/admin/` → API टेस्ट** →
*टेस्ट चलाएँ*। (यही काम कमांड लाइन वाले `api_test.php` का है।)

---

## चरण 8 — डोमेन को `public/` से जोड़ना

hPanel → **Websites → Manage → Advanced → Change website root** →
`mandiupdate/public` चुनें।

**यह सबसे ज़रूरी सुरक्षा चरण है।** इससे सिर्फ़ `public/` फ़ोल्डर इंटरनेट पर खुलता है;
`.env`, कोड, लॉग और बैकअप बाहर से पहुँच से दूर रहते हैं।

अगर आपका प्लान website root बदलने नहीं देता, तो पूरा फ़ोल्डर `public_html` में रखें —
प्रोजेक्ट की `.htaccess` अपने आप `public/` पर भेज देगी और बाकी फ़ोल्डर ब्लॉक कर देगी।
फिर भी root बदलना ही बेहतर है।

---

## चरण 9 — HTTPS चालू करना

hPanel → **Security → SSL** → मुफ़्त SSL इंस्टॉल करें। साइट पहले से HTTP को HTTPS पर
भेजती है, और `.env` में `SESSION_SECURE_COOKIE=true` इसी के साथ काम करता है।

---

## चरण 10 — API जाँच सफल होने के बाद: पहला इम्पोर्ट

एडमिन → **इम्पोर्ट लॉग** → *अभी इम्पोर्ट चलाएँ*
(या SSH में: `php cron/import_mandi_prices.php --max=2000`)

पहली बार `--max` लगाकर छोटा इम्पोर्ट करें, लॉग देखें, फिर पूरा चलाएँ:

```bash
php cron/import_mandi_prices.php --force
```

### एक क्वेरी में सिर्फ़ 10,000 पंक्तियाँ

data.gov.in का यह endpoint Elasticsearch पर चलता है और `offset + limit` को
10,000 से आगे नहीं जाने देता। पेज साइज़ 1000 है, इसलिए किसी एक क्वेरी का
दसवाँ पेज आख़िरी होता है — offset 10000 माँगने पर रिकॉर्ड नहीं, यह जवाब आता है:

```
"Result window is too large, from + size must be less than or equal to: [10000]"
```

यह सीमा **एक क्वेरी पर** है, पूरे डेटासेट पर नहीं। इसलिए जब चलना बीच में रुकता
है तो इम्पोर्टर वही फ़ीड **एक-एक राज्य** के लिए दोबारा माँगता है (और जो राज्य
तब भी बड़ा हो, उसे ज़िले-दर-ज़िला), क्योंकि हर क्वेरी फिर से offset 0 से शुरू
होती है। राज्यों के नाम कहीं से गढ़े नहीं जाते — जो नाम फ़ीड में दिखे और जो
डेटाबेस में पहले से हैं, वही इस्तेमाल होते हैं। जो पंक्तियाँ पहले आ चुकी हैं वे
record hash से पहचान ली जाती हैं और "skipped" गिनी जाती हैं।

पूरे रन में कितनी API कॉल हो सकती हैं यह `MANDI_API_MAX_PAGES` तय करता है
(डिफ़ॉल्ट 250)। सिर्फ़ पहले 10,000 रिकॉर्ड चाहिए हों तो `--no-partition` लगाएँ।

---

## चरण 11 — Cron Jobs लगाना

hPanel → **Advanced → Cron Jobs** → Custom:

```
# हर घंटे भाव अपडेट (IMPORT_FREQUENCY_MINUTES=60 से मेल खाना चाहिए)
0 * * * * /usr/bin/php /home/uXXXXXXX/mandiupdate/cron/import_mandi_prices.php >> /home/uXXXXXXX/mandiupdate/storage/logs/cron.log 2>&1

# रोज़ रात 2:30 बजे डेटाबेस बैकअप
30 2 * * * /usr/bin/php /home/uXXXXXXX/mandiupdate/bin/backup_database.php >> /home/uXXXXXXX/mandiupdate/storage/logs/backup.log 2>&1
```

`uXXXXXXX` की जगह अपना असली यूज़रनेम डालें (File Manager में पथ ऊपर दिखता है)।

15 मिनट से तेज़ शेड्यूल न रखें — यह सरकारी सर्वर है। ऐप ख़ुद भी समय से पहले दोबारा
चलने से मना कर देता है।

---

## चरण 12 — आख़िरी जाँच

- [ ] `https://आपका-डोमेन.com/` खुलता है और असली भाव दिखते हैं
- [ ] `https://आपका-डोमेन.com/.env` खोलने पर **403/404** आए — फ़ाइल की सामग्री कभी नहीं
- [ ] `https://आपका-डोमेन.com/robots.txt` में आपका डोमेन दिखे
- [ ] `https://आपका-डोमेन.com/sitemap.xml` खुले
- [ ] `/admin/` लॉगिन माँगे
- [ ] SSH हो तो: `php bin/security_check.php` — 0 failures आए
- [ ] Google Search Console में `sitemap.xml` सबमिट करें

---

## API जाँच — रिपोर्ट में क्या देखना है

यह सबसे महत्वपूर्ण चरण है, इसलिए अलग से:

रिपोर्ट में **"Canonical mapping"** नाम की तालिका देखें। हर ज़रूरी फ़ील्ड
(`state`, `district`, `market`, `commodity`, `arrival_date`, `modal_price`) के सामने
API का असली फ़ील्ड नाम दिखना चाहिए। अगर किसी के सामने **NOT FOUND** लिखा है, तो
इम्पोर्टर जान-बूझकर कुछ भी नहीं लिखेगा — यह सुरक्षा है, ख़राबी नहीं।

सब मिल जाए तो रिपोर्ट में दिया गया `field_map` वाला हिस्सा कॉपी करके
`config/api.php` में चिपका दें। इसके बाद अगर सरकार कभी फ़ील्ड का नाम बदले, तो
साइट चुपचाप ख़ाली होने के बजाय साफ़ त्रुटि दिखाएगी।

**साथ ही:** data.gov.in पर उस डेटासेट के पेज पर लाइसेंस/उपयोग की शर्तें ज़रूर पढ़ लें —
ख़ासकर विज्ञापन (AdSense) के साथ उपयोग को लेकर। यह जाँच मैं आपकी ओर से नहीं कर सका।

---

## कुछ गड़बड़ हो तो

| लक्षण | कारण / हल |
|---|---|
| सफ़ेद या 500 पेज | `.env` में `DB_*` गलत, या टेबल नहीं बनीं। `storage/logs/` में आज की लॉग फ़ाइल देखें |
| "डेटाबेस से कनेक्ट नहीं हो सका" | DB नाम/यूज़र/पासवर्ड जाँचें; Hostinger पर `DB_HOST=localhost` ही रहता है |
| भाव खाली हैं | अभी इम्पोर्ट नहीं चला, या API जाँच सफल नहीं हुई — एडमिन → इम्पोर्ट लॉग देखें |
| CSS टूटा हुआ दिखे | website root `public/` पर नहीं है (चरण 8) |
| Cron नहीं चला | पथ में `uXXXXXXX` सही है? `storage/logs/cron.log` देखें |
| इम्पोर्ट "SKIPPED" कहे | तय अंतराल पूरा नहीं हुआ — यह सामान्य है; तुरंत चलाने के लिए "Retry Now" |
| "Result window is too large" | यह API की सीमा है, ख़राबी नहीं — इम्पोर्टर अपने आप राज्य-दर-राज्य बाँटकर बाक़ी डेटा लाता है (चरण 10 देखें) |
| लॉग में "Page ceiling reached" | `.env` में `MANDI_API_MAX_PAGES` बढ़ाएँ (डिफ़ॉल्ट 250) |

लॉग फ़ाइलें: `storage/logs/` में तारीख़ के हिसाब से (`2026-08-20.log`)।
API कुंजी इनमें कभी सादे रूप में नहीं लिखी जाती।

---

## अपडेट कैसे करें

**SSH:** `cd ~/mandiupdate && git pull && php bin/migrate.php`
(फिर एडमिन → सिस्टम → *कैश साफ़ करें*)

**बिना SSH:** नया ZIP डाउनलोड करके फ़ाइलें बदलें — पर `.env` और `storage/` को
**न छुएँ**। अगर नई माइग्रेशन फ़ाइल आई हो तो phpMyAdmin में सिर्फ़ वही चलाएँ।
