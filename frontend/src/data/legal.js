// Privacy Policy and Terms of Use shown at /privacy and /terms.
//
// TEMPLATE: written for Egypt's Personal Data Protection Law No. 151 of 2020 and its
// Executive Regulations (Ministerial Decision 816/2025), the Consumer Protection Law
// No. 181 of 2018, and how Farahna works today. Have an Egyptian lawyer review it and
// fill in every [bracketed] item before launch.
//
// When the wording changes in a way users must accept again, bump LEGAL_VERSION here
// and `legal.version` in farahna/config/legal.php so new sign-ups record the new one.
// Every text is [English, Arabic]; Arabic is the primary version.

export const LEGAL_VERSION = '2026-12-07'
export const SUPPORT_EMAIL = 'hello@farahna.eg'
export const PRIVACY_EMAIL = 'privacy@farahna.eg'

export const legalDocs = {
  privacy: {
    title: ['Privacy Policy', 'سياسة الخصوصية'],
    intro: [
      'This policy explains what personal data Farahna collects when you use our website, why we collect it, who we share it with, and the rights you have under Egypt\'s Personal Data Protection Law No. 151 of 2020. If the Arabic and English versions differ, the Arabic version applies.',
      'توضّح هذه السياسة البيانات الشخصية التي تجمعها "فرحنا" عند استخدامك للموقع، وسبب جمعها، والجهات التي نشاركها معها، والحقوق المكفولة لك بموجب قانون حماية البيانات الشخصية المصري رقم 151 لسنة 2020. وفي حال وجود اختلاف بين النسختين العربية والإنجليزية، يُعتد بالنسخة العربية.',
    ],
    sections: [
      {
        id: 'who-we-are',
        title: ['1. Who we are', '١. من نحن'],
        paras: [
          [
            'Farahna is an online marketplace that helps couples in Mansoura find and book wedding halls, photographers, makeup artists and dress shops. The website is operated by [Company legal name], [commercial register number], [registered address], Egypt ("Farahna", "we"). We are the data controller for the personal data described in this policy.',
            '"فرحنا" منصة إلكترونية تساعد العرسان في المنصورة على إيجاد وحجز قاعات الأفراح والمصوّرين وخبيرات التجميل ومحلات الفساتين. يدير الموقع [الاسم القانوني للشركة]، سجل تجاري رقم [رقم السجل]، ومقرها [العنوان المسجل]، جمهورية مصر العربية ("فرحنا" أو "نحن"). ونحن المتحكم في البيانات الشخصية الموضحة في هذه السياسة.',
          ],
          [
            'Data Protection Officer: [DPO name], reachable at ' + PRIVACY_EMAIL + '.',
            'مسؤول حماية البيانات: [اسم المسؤول]، ويمكن التواصل معه عبر ' + PRIVACY_EMAIL + '.',
          ],
        ],
      },
      {
        id: 'what-we-collect',
        title: ['2. The data we collect', '٢. البيانات التي نجمعها'],
        paras: [['We only collect what we need to run the service:', 'نجمع فقط ما نحتاجه لتشغيل الخدمة:']],
        items: [
          ['Account data: your name, email address, mobile number, password (stored encrypted, never readable by us), language, and whether you are a couple or a vendor.', 'بيانات الحساب: الاسم، والبريد الإلكتروني، ورقم الموبايل، وكلمة السر (تُخزَّن مشفّرة ولا يمكننا قراءتها)، واللغة، ونوع الحساب (عروسان أو مورّد).'],
          ['Verification data: one-time codes we send to your email, by SMS or by WhatsApp, and the time you verified.', 'بيانات التحقق: أكواد التحقق التي نرسلها إلى بريدك الإلكتروني أو عبر الرسائل القصيرة أو واتساب، ووقت إتمام التحقق.'],
          ['Wedding details you choose to share: event date, guest count, budget, preferred area, inquiries, messages and quotes exchanged with vendors, bookings and favourites.', 'تفاصيل الفرح التي تختار مشاركتها: تاريخ المناسبة، وعدد المدعوين، والميزانية، والمنطقة المفضلة، والاستفسارات والرسائل وعروض الأسعار المتبادلة مع المورّدين، والحجوزات، والمفضلة.'],
          ['Payment data: the amount, status and reference of each deposit or payment. Card and wallet details are entered on the payment provider\'s page (Paymob) and are never stored by Farahna.', 'بيانات الدفع: قيمة كل عربون أو دفعة وحالتها ورقمها المرجعي. أما بيانات البطاقة أو المحفظة فتُدخَل على صفحة مزوّد الدفع (Paymob) ولا تخزّنها "فرحنا" مطلقاً.'],
          ['Reviews and content: reviews you write after a completed booking, and for vendors, business details, photos, packages and prices.', 'التقييمات والمحتوى: التقييمات التي تكتبها بعد إتمام الحجز، وبالنسبة للمورّدين: بيانات النشاط والصور والباقات والأسعار.'],
          ['Messages to our AI assistants: what you type into the wedding planner, budget and timeline tools, and, if you use dress try-on, the photo you upload.', 'ما ترسله إلى المساعدات الذكية: ما تكتبه في مخطط الفرح وأدوات الميزانية والجدول الزمني، وكذلك الصورة التي ترفعها إذا استخدمت ميزة تجربة الفستان.'],
          ['Technical data: IP address, device and browser type, pages visited, and security logs used to keep accounts safe and stop abuse.', 'البيانات التقنية: عنوان IP، ونوع الجهاز والمتصفح، والصفحات التي تزورها، وسجلات الأمان المستخدمة لحماية الحسابات ومنع إساءة الاستخدام.'],
        ],
      },
      {
        id: 'why',
        title: ['3. Why we use it, and on what legal basis', '٣. أغراض الاستخدام والأساس القانوني'],
        items: [
          ['To create and secure your account and verify your email or phone: needed to provide the service you asked for.', 'إنشاء حسابك وتأمينه والتحقق من بريدك أو رقمك: لازم لتقديم الخدمة التي طلبتها.'],
          ['To send your inquiries to vendors, deliver their quotes and replies, and manage bookings, deposits, refunds and disputes: needed to perform our agreement with you.', 'إرسال استفساراتك إلى المورّدين وتوصيل ردودهم وعروضهم، وإدارة الحجوزات والعربون والاسترداد والشكاوى: لازم لتنفيذ اتفاقنا معك.'],
          ['To keep financial records and respond to lawful requests from authorities: required by law.', 'الاحتفاظ بالسجلات المالية والاستجابة للطلبات القانونية من الجهات المختصة: التزام قانوني.'],
          ['To prevent fraud, fake reviews and misuse, and to improve the website: our legitimate interest, balanced against your rights.', 'منع الاحتيال والتقييمات المزيفة وإساءة الاستخدام، وتحسين الموقع: مصلحة مشروعة لنا مع مراعاة حقوقك.'],
          ['To send marketing messages and offers: only with your separate consent, which you can withdraw at any time.', 'إرسال الرسائل التسويقية والعروض: فقط بعد موافقتك المستقلة، ويمكنك سحبها في أي وقت.'],
          ['To run the optional AI features you choose to use: your request when you use them.', 'تشغيل ميزات الذكاء الاصطناعي الاختيارية: بناءً على طلبك عند استخدامها.'],
        ],
      },
      {
        id: 'sharing',
        title: ['4. Who we share it with', '٤. الجهات التي نشارك معها البيانات'],
        paras: [['We do not sell your personal data. We share it only as follows:', 'لا نبيع بياناتك الشخصية. ونشاركها فقط في الحالات التالية:']],
        items: [
          ['Vendors you contact: your name, phone, event details and messages go to the vendor you send an inquiry to or book with, so they can reply and serve you.', 'المورّدون الذين تتواصل معهم: يصل اسمك ورقمك وتفاصيل مناسبتك ورسائلك إلى المورّد الذي تراسله أو تحجز معه، حتى يتمكن من الرد عليك وخدمتك.'],
          ['Payment provider: Paymob processes deposits and refunds.', 'مزوّد الدفع: تتولى Paymob معالجة العربون والمبالغ المستردة.'],
          ['Messaging providers: Google (Gmail) for verification emails, Meta (WhatsApp) and an SMS gateway for verification codes and booking notices.', 'مزوّدو الرسائل: Google (Gmail) لرسائل التحقق عبر البريد، وMeta (واتساب) ومزوّد رسائل قصيرة لأكواد التحقق وإشعارات الحجز.'],
          ['AI providers: when you use an AI feature, the text you send goes to Anthropic (Claude) or Google (Gemini), and a try-on photo goes to fal.ai. We send only what the feature needs and do not include your phone number or email. These providers process it to produce the answer.', 'مزوّدو الذكاء الاصطناعي: عند استخدامك لميزة ذكية، يُرسَل النص إلى Anthropic (Claude) أو Google (Gemini)، وتُرسَل صورة تجربة الفستان إلى fal.ai. نرسل فقط ما تحتاجه الميزة دون رقم الموبايل أو البريد الإلكتروني، ويعالجه المزوّد لإنتاج الرد.'],
          ['Hosting and maps: our hosting provider [hosting provider] stores the website and database, and Google Maps shows vendor locations.', 'الاستضافة والخرائط: يستضيف [اسم مزوّد الاستضافة] الموقع وقاعدة البيانات، وتعرض خرائط Google مواقع المورّدين.'],
          ['Authorities: when an Egyptian law or a court or competent authority requires it.', 'الجهات الرسمية: عندما يُلزمنا بذلك قانون مصري أو حكم قضائي أو جهة مختصة.'],
        ],
      },
      {
        id: 'transfers',
        title: ['5. Transfers outside Egypt', '٥. نقل البيانات خارج مصر'],
        paras: [[
          'Some of the providers above (such as Anthropic, Google, Meta and fal.ai) process data on servers outside Egypt. We transfer data abroad only as allowed by Law 151 of 2020, to recipients that provide protection not lower than Egyptian law, and after obtaining any licence or permit required from the Personal Data Protection Centre. [Licence number, once issued.]',
          'يعالج بعض المزوّدين المذكورين (مثل Anthropic وGoogle وMeta وfal.ai) البيانات على خوادم خارج مصر. ولا ننقل البيانات إلى الخارج إلا في الحدود التي يسمح بها القانون رقم 151 لسنة 2020، وإلى جهات توفر مستوى حماية لا يقل عن القانون المصري، وبعد الحصول على الترخيص أو التصريح اللازم من مركز حماية البيانات الشخصية. [رقم الترخيص بعد صدوره.]',
        ]],
      },
      {
        id: 'retention',
        title: ['6. How long we keep it', '٦. مدة الاحتفاظ بالبيانات'],
        items: [
          ['Account data: while your account is open, and deleted or anonymised within [90] days after you close it.', 'بيانات الحساب: طوال فترة فتح الحساب، وتُحذف أو تُجهَّل خلال [90] يوماً من إغلاقه.'],
          ['Bookings, payments and invoices: [5] years, or longer if tax or commercial law requires.', 'الحجوزات والمدفوعات والفواتير: [5] سنوات، أو مدة أطول إذا اشترطت قوانين الضرائب أو التجارة ذلك.'],
          ['Verification codes: they expire within minutes and are deleted shortly after.', 'أكواد التحقق: تنتهي صلاحيتها خلال دقائق وتُحذف بعدها بفترة قصيرة.'],
          ['AI chats: we do not keep the text of your AI conversations on our servers, only usage counts (number of requests and cost). Try-on photos are not stored by Farahna after the result is returned.', 'محادثات الذكاء الاصطناعي: لا نحتفظ بنص محادثاتك على خوادمنا، بل بعدد الطلبات وتكلفتها فقط. ولا تحتفظ "فرحنا" بصور تجربة الفستان بعد إرجاع النتيجة.'],
          ['Security logs: up to [12] months.', 'سجلات الأمان: حتى [12] شهراً.'],
        ],
      },
      {
        id: 'rights',
        title: ['7. Your rights', '٧. حقوقك'],
        paras: [['Under Law 151 of 2020 you have the right to:', 'يكفل لك القانون رقم 151 لسنة 2020 الحق في:']],
        items: [
          ['know what personal data we hold about you and get a copy of it;', 'معرفة البيانات الشخصية التي نحتفظ بها عنك والحصول على نسخة منها؛'],
          ['withdraw any consent you gave, at any time;', 'سحب أي موافقة سبق أن منحتها، في أي وقت؛'],
          ['correct, update or complete your data;', 'تصحيح بياناتك أو تحديثها أو استكمالها؛'],
          ['have your data deleted or its processing limited, unless the law requires us to keep it;', 'حذف بياناتك أو تقييد معالجتها، ما لم يُلزمنا القانون بالاحتفاظ بها؛'],
          ['object to processing that does not match the purpose you were told about;', 'الاعتراض على أي معالجة لا تتفق مع الغرض الذي أُبلغت به؛'],
          ['be told if your data is involved in a security breach.', 'إخطارك إذا تعرّضت بياناتك لأي اختراق أمني.'],
        ],
        after: [[
          'You can edit most of your data from your account. For anything else email ' + PRIVACY_EMAIL + ' from the address on your account. We reply within [30] days. If you are not satisfied, you can complain to the Personal Data Protection Centre.',
          'يمكنك تعديل أغلب بياناتك من حسابك مباشرة. ولأي طلب آخر راسلنا على ' + PRIVACY_EMAIL + ' من البريد المسجّل في حسابك، وسنرد خلال [30] يوماً. وإذا لم تكن راضياً عن الرد، يحق لك تقديم شكوى إلى مركز حماية البيانات الشخصية.',
        ]],
      },
      {
        id: 'security',
        title: ['8. How we protect your data', '٨. كيف نحمي بياناتك'],
        paras: [[
          'We use encrypted connections (HTTPS), hashed passwords, one-time codes, access limited to staff who need it, and rate limits against abuse. No system is perfectly secure. If a breach affects your data, we will notify the Personal Data Protection Centre within 72 hours of discovering it and notify you as the law requires.',
          'نستخدم اتصالات مشفّرة (HTTPS)، وكلمات سر مشفّرة، وأكواد تحقق لمرة واحدة، ونقصر الوصول على العاملين الذين يحتاجونه، ونضع حدوداً لعدد المحاولات لمنع إساءة الاستخدام. ولا يوجد نظام آمن تماماً؛ وفي حال وقوع اختراق يمس بياناتك، سنُخطر مركز حماية البيانات الشخصية خلال 72 ساعة من اكتشافه، ونُخطرك وفقاً لما يقتضيه القانون.',
        ]],
      },
      {
        id: 'cookies',
        title: ['9. Cookies and local storage', '٩. ملفات تعريف الارتباط والتخزين المحلي'],
        paras: [[
          'We store a sign-in token, your language choice and your comparison list in your browser so the site works. We do not use advertising cookies. If we add analytics later, we will update this policy first.',
          'نحفظ في متصفحك رمز تسجيل الدخول واختيار اللغة وقائمة المقارنة حتى يعمل الموقع بشكل صحيح. ولا نستخدم ملفات تعريف ارتباط إعلانية، وإذا أضفنا أدوات تحليل لاحقاً فسنحدّث هذه السياسة أولاً.',
        ]],
      },
      {
        id: 'children',
        title: ['10. Age', '١٠. السن'],
        paras: [[
          'Farahna is for adults. You must be 18 or older to create an account. We do not knowingly collect data from children; if you believe a child has given us data, contact us and we will delete it.',
          '"فرحنا" مخصصة للبالغين، ويجب ألا يقل عمرك عن 18 عاماً لإنشاء حساب. ولا نجمع عن علم بيانات الأطفال؛ وإذا علمت أن طفلاً قدّم لنا بيانات، تواصل معنا وسنحذفها.',
        ]],
      },
      {
        id: 'changes',
        title: ['11. Changes to this policy', '١١. التعديلات على هذه السياسة'],
        paras: [[
          'We may update this policy. We will show the new date at the top and, for important changes, tell you by email or on the website before they apply.',
          'قد نحدّث هذه السياسة من وقت لآخر، وسنعرض تاريخ التحديث في أعلى الصفحة، وفي حال التغييرات الجوهرية سنُبلغك عبر البريد الإلكتروني أو على الموقع قبل سريانها.',
        ]],
      },
    ],
  },

  terms: {
    title: ['Terms of Use', 'شروط الاستخدام'],
    intro: [
      'These terms are an agreement between you and Farahna. By creating an account or using the website you accept them. Please also read our Privacy Policy. If the Arabic and English versions differ, the Arabic version applies.',
      'تمثّل هذه الشروط اتفاقاً بينك وبين "فرحنا"، وبإنشائك حساباً أو استخدامك للموقع فإنك توافق عليها. يُرجى أيضاً قراءة سياسة الخصوصية. وفي حال وجود اختلاف بين النسختين العربية والإنجليزية، يُعتد بالنسخة العربية.',
    ],
    sections: [
      {
        id: 'service',
        title: ['1. What Farahna does', '١. طبيعة خدمة "فرحنا"'],
        paras: [[
          'Farahna is a marketplace that connects couples with independent wedding vendors (halls, photographers, makeup artists and dress shops). The vendor, not Farahna, provides the wedding service and is responsible for it. Farahna provides the listing, messaging, booking and protected-deposit tools.',
          '"فرحنا" منصة وسيطة تربط العرسان بمورّدين مستقلين لخدمات الأفراح (قاعات، ومصوّرين، وخبيرات تجميل، ومحلات فساتين). والمورّد، وليس "فرحنا"، هو من يقدّم خدمة الفرح ويتحمّل مسؤوليتها، بينما توفّر "فرحنا" أدوات العرض والمراسلة والحجز وحماية العربون.',
        ]],
      },
      {
        id: 'accounts',
        title: ['2. Your account', '٢. حسابك'],
        items: [
          ['You must be 18 or older and give true, current information.', 'يجب ألا يقل عمرك عن 18 عاماً، وأن تقدّم بيانات صحيحة ومحدّثة.'],
          ['Keep your password and verification codes private. You are responsible for activity on your account. Tell us right away if you think someone else has used it.', 'حافظ على سرية كلمة السر وأكواد التحقق، فأنت مسؤول عن أي نشاط يتم من خلال حسابك. وأبلغنا فوراً إذا اشتبهت في استخدام غيرك له.'],
          ['One person or business per account. Vendors must have the right to represent the business they list.', 'حساب واحد لكل شخص أو نشاط تجاري، ويجب أن يكون للمورّد الحق في تمثيل النشاط الذي يعرضه.'],
        ],
      },
      {
        id: 'bookings',
        title: ['3. Inquiries, quotes and bookings', '٣. الاستفسارات وعروض الأسعار والحجوزات'],
        items: [
          ['Prices on listings are a guide. The binding price, package and conditions are those in the quote the vendor sends and you accept on Farahna.', 'الأسعار المعروضة استرشادية، والسعر والباقة والشروط الملزمة هي الواردة في عرض السعر الذي يرسله المورّد وتقبله أنت على "فرحنا".'],
          ['A booking is confirmed when the deposit is paid. The default deposit is 20% of the booking total unless the quote says otherwise.', 'يُعتبر الحجز مؤكداً عند سداد العربون، والعربون الافتراضي 20% من إجمالي قيمة الحجز ما لم يحدد عرض السعر غير ذلك.'],
          ['Each confirmed booking records the version of the cancellation policy that applies to it.', 'يُسجَّل مع كل حجز مؤكد إصدار سياسة الإلغاء المطبّقة عليه.'],
        ],
      },
      {
        id: 'payments',
        title: ['4. Deposits and payments', '٤. العربون والمدفوعات'],
        paras: [[
          'Payments made through Farahna are processed by Paymob. Farahna holds the deposit and releases it to the vendor only after the event, once the dispute window has closed. Paying a vendor outside Farahna is at your own risk and is not covered by deposit protection.',
          'تُعالَج المدفوعات التي تتم عبر "فرحنا" من خلال Paymob، وتحتفظ "فرحنا" بالعربون ولا تحوّله إلى المورّد إلا بعد المناسبة وانتهاء مهلة تقديم الشكاوى. والدفع للمورّد خارج "فرحنا" يكون على مسؤوليتك ولا تشمله حماية العربون.',
        ]],
      },
      {
        id: 'cancellation',
        title: ['5. Cancellation and refunds', '٥. الإلغاء واسترداد المبالغ'],
        paras: [['Unless the accepted quote states a different policy, the standard policy is:', 'ما لم ينص عرض السعر المقبول على سياسة مختلفة، تُطبَّق السياسة القياسية التالية:']],
        items: [
          ['Cancel within 24 hours of paying (cooling-off period): full refund.', 'الإلغاء خلال 24 ساعة من الدفع (فترة المراجعة): استرداد كامل المبلغ.'],
          ['Cancel 30 days or more before the event: 75% of the amount paid is refunded.', 'الإلغاء قبل المناسبة بـ 30 يوماً أو أكثر: استرداد 75% من المبلغ المدفوع.'],
          ['Cancel 14 to 29 days before the event: 50% is refunded.', 'الإلغاء قبل المناسبة بمدة من 14 إلى 29 يوماً: استرداد 50%.'],
          ['Cancel less than 14 days before the event: no refund.', 'الإلغاء قبل المناسبة بأقل من 14 يوماً: لا يُسترد أي مبلغ.'],
          ['If the vendor cancels or fails to provide the service, you receive a full refund of what you paid through Farahna.', 'إذا ألغى المورّد الحجز أو لم يقدّم الخدمة، تستردّ كامل ما دفعته عبر "فرحنا".'],
        ],
        after: [[
          'Refunds go back to the original payment method and may take up to [14] working days depending on your bank or wallet. Nothing in these terms limits your rights under the Consumer Protection Law No. 181 of 2018.',
          'تُردّ المبالغ إلى وسيلة الدفع الأصلية، وقد يستغرق ذلك حتى [14] يوم عمل بحسب البنك أو المحفظة. ولا يُخل أي مما ورد في هذه الشروط بحقوقك المقررة في قانون حماية المستهلك رقم 181 لسنة 2018.',
        ]],
      },
      {
        id: 'disputes',
        title: ['6. Problems with a booking', '٦. المشكلات المتعلقة بالحجز'],
        paras: [[
          'If something goes wrong, open a dispute from your account within 3 days after the event. Our team reviews the booking, messages and evidence from both sides and decides whether to refund, partly refund or release the deposit. You can also contact the Consumer Protection Agency.',
          'إذا واجهت أي مشكلة، افتح شكوى من حسابك خلال 3 أيام من تاريخ المناسبة. يراجع فريقنا الحجز والرسائل والأدلة المقدمة من الطرفين، ثم يقرر رد المبلغ كلياً أو جزئياً أو تحويل العربون إلى المورّد. ويحق لك أيضاً التواصل مع جهاز حماية المستهلك.',
        ]],
      },
      {
        id: 'vendors',
        title: ['7. Extra rules for vendors', '٧. التزامات إضافية على المورّدين'],
        items: [
          ['Your listing, photos, prices and availability must be accurate and yours to publish. Photos must show your real venue or work.', 'يجب أن تكون بيانات صفحتك وصورك وأسعارك ومواعيدك المتاحة صحيحة ومملوكة لك أو مصرّحاً لك بنشرها، وأن تُظهر الصور مكانك أو أعمالك الحقيقية.'],
          ['Honour quotes you send and bookings you accept, and hold the necessary licences for your business.', 'الالتزام بعروض الأسعار التي ترسلها والحجوزات التي تقبلها، والحصول على التراخيص اللازمة لنشاطك.'],
          ['Use couples\' data only to serve their booking. Do not use it for unrelated marketing or share it with others.', 'استخدام بيانات العرسان فقط لخدمة حجزهم، وعدم استخدامها في تسويق غير ذي صلة أو مشاركتها مع الغير.'],
          ['Farahna charges vendors the commission or fees shown in the vendor dashboard or your vendor agreement. Farahna may verify, hide or remove listings that break these terms.', 'تتقاضى "فرحنا" من المورّدين العمولة أو الرسوم الموضحة في لوحة المورّد أو في اتفاقية المورّد، ويحق لها التحقق من الصفحات أو إخفاؤها أو حذفها إذا خالفت هذه الشروط.'],
        ],
      },
      {
        id: 'reviews',
        title: ['8. Reviews and content', '٨. التقييمات والمحتوى'],
        paras: [[
          'Only couples with a completed booking can leave a review. Reviews must be honest and about your own experience. We may remove content that is false, offensive, discloses someone\'s private information or breaks Egyptian law. You keep ownership of what you post and give Farahna a free licence to display it on the service.',
          'لا يحق كتابة التقييم إلا للعرسان الذين أتمّوا حجزاً فعلياً، ويجب أن يكون التقييم صادقاً ومعبّراً عن تجربتك الشخصية. ويحق لنا حذف أي محتوى كاذب أو مسيء أو يكشف معلومات خاصة بالغير أو يخالف القانون المصري. وتظل ملكية ما تنشره لك، مع منح "فرحنا" ترخيصاً مجانياً بعرضه ضمن الخدمة.',
        ]],
      },
      {
        id: 'ai',
        title: ['9. AI features', '٩. ميزات الذكاء الاصطناعي'],
        paras: [[
          'The planner, budget, timeline, listing-writer, review-summary and try-on features use artificial intelligence. Their answers are suggestions and can be wrong. Always confirm prices, dates and availability with the vendor. Dress try-on images are approximate and do not guarantee fit or look. Do not upload photos of other people without their permission.',
          'تعتمد ميزات مخطط الفرح والميزانية والجدول الزمني وكتابة وصف الصفحة وتلخيص التقييمات وتجربة الفستان على الذكاء الاصطناعي، ونتائجها اقتراحات قد تحتمل الخطأ. لذا تأكد دائماً من الأسعار والمواعيد والتوافر مع المورّد. وصور تجربة الفستان تقريبية ولا تضمن المقاس أو الشكل النهائي. ولا ترفع صوراً لأشخاص آخرين دون إذنهم.',
        ]],
      },
      {
        id: 'prohibited',
        title: ['10. What is not allowed', '١٠. الاستخدامات المحظورة'],
        items: [
          ['Fake accounts, fake inquiries or fake reviews.', 'الحسابات أو الاستفسارات أو التقييمات المزيفة.'],
          ['Harassing vendors, couples or our staff.', 'مضايقة المورّدين أو العرسان أو فريق العمل.'],
          ['Copying or scraping the website, or trying to break its security.', 'نسخ محتوى الموقع أو استخراجه آلياً، أو محاولة اختراق أنظمته.'],
          ['Using Farahna to avoid fees by moving a booking found on Farahna off the platform.', 'استخدام "فرحنا" للتهرب من الرسوم بنقل حجز تم التعرف عليه عبر المنصة إلى خارجها.'],
        ],
      },
      {
        id: 'liability',
        title: ['11. Responsibility', '١١. حدود المسؤولية'],
        paras: [[
          'Vendors are responsible for the services they provide. To the extent Egyptian law allows, Farahna is not liable for a vendor\'s acts or failures beyond the amount paid through Farahna for the booking concerned. This does not limit liability that cannot be limited by law.',
          'المورّدون مسؤولون عن الخدمات التي يقدّمونها. وفي الحدود التي يسمح بها القانون المصري، لا تتحمّل "فرحنا" مسؤولية تصرفات المورّد أو تقصيره بما يتجاوز المبلغ المدفوع عبر "فرحنا" للحجز المعني، ولا يُقيّد ذلك أي مسؤولية لا يجوز قانوناً تقييدها.',
        ]],
      },
      {
        id: 'ending',
        title: ['12. Closing your account', '١٢. إغلاق الحساب'],
        paras: [[
          'You can close your account at any time by contacting us. We may suspend or close accounts that break these terms. Bookings already paid are handled under the cancellation policy above.',
          'يمكنك إغلاق حسابك في أي وقت بالتواصل معنا، ويحق لنا تعليق أو إغلاق الحسابات المخالفة لهذه الشروط. أما الحجوزات المدفوعة بالفعل فتُعامَل وفق سياسة الإلغاء الموضحة أعلاه.',
        ]],
      },
      {
        id: 'law',
        title: ['13. Governing law and changes', '١٣. القانون الواجب التطبيق والتعديلات'],
        paras: [
          [
            'These terms are governed by the laws of the Arab Republic of Egypt. Disputes go to the competent courts of [Mansoura].',
            'تخضع هذه الشروط لقوانين جمهورية مصر العربية، وتختص محاكم [المنصورة] بنظر أي نزاع ينشأ عنها.',
          ],
          [
            'We may update these terms. We will show the new date at the top and tell you before important changes apply. Questions: ' + SUPPORT_EMAIL + '.',
            'قد نعدّل هذه الشروط، وسنعرض تاريخ التحديث في أعلى الصفحة ونُبلغك قبل سريان أي تغيير جوهري. للاستفسارات: ' + SUPPORT_EMAIL + '.',
          ],
        ],
      },
    ],
  },
}
