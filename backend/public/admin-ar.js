(() => {
    const phrases = {
        'Home banners':'بنرات الصفحة الرئيسية', 'Home page banners':'إعلانات الصفحة الرئيسية', 'Home screen':'الشاشة الرئيسية',
        'Upload home banners':'رفع إعلانات الصفحة الرئيسية', 'Each selected image becomes its own slide. JPG, PNG, or WebP; up to 10 MB per image and 12 images per upload.':'كل صورة تختارها تصبح إعلانًا مستقلًا. يدعم JPG وPNG وWebP حتى 10 ميغابايت للصورة و12 صورة في المرة.',
        'Shared title (optional)':'عنوان موحد (اختياري)', 'Banner images':'صور الإعلانات', 'Save banners':'حفظ الإعلانات', 'Uploaded home banners':'إعلانات الصفحة الرئيسية المرفوعة',
        'The app shows published images in display order and refreshes the carousel every 3 seconds.':'يعرض التطبيق الصور المنشورة حسب الترتيب، ويتحرك شريط الإعلانات كل 3 ثوانٍ.',
        'No home banners yet. Upload one or more images above.':'لا توجد إعلانات للصفحة الرئيسية. ارفع صورة واحدة أو أكثر من الأعلى.',
        'Live Platform':'منصة البث المباشر', 'ADMIN OPERATIONS':'إدارة المنصة', 'OPERATIONS CONSOLE':'لوحة تشغيل المنصة',
        'Welcome back':'مرحبًا بعودتك', 'Sign in with your separate administrator account':'سجّل الدخول بحساب الإدارة المخصص',
        'Username or administrator email':'اسم المستخدم أو بريد المدير', 'Password':'كلمة المرور', 'Sign in securely':'تسجيل الدخول بأمان',
        'Administrator accounts are provisioned from the server command line. A normal user account or mobile API token cannot access this dashboard':'تُنشأ حسابات الإدارة من الخادم. لا يمكن لحساب مستخدم عادي أو رمز التطبيق الوصول إلى هذه اللوحة.',
        'Authenticator check':'التحقق بخطوة إضافية', 'Enter a six-digit authenticator code or one unused recovery code. This sign-in challenge expires after five minutes.':'أدخل رمز التحقق المكوّن من 6 أرقام أو رمز استرداد غير مستخدم. تنتهي صلاحية هذا الطلب بعد خمس دقائق.',
        'Authenticator or recovery code':'رمز التحقق أو الاسترداد', 'Verify and sign in':'تحقق وسجّل الدخول',
        'Workspace':'مساحة العمل', 'System':'النظام', 'Overview':'نظرة عامة', 'Users':'المستخدمون', 'Live rooms':'الغرف المباشرة', 'Group rooms':'الغرف الجماعية',
        'PK battles':'منافسات PK', 'Rankings & levels':'الترتيب والمستويات', 'Gift catalog':'كتالوج الهدايا', 'Finance':'المالية', 'Reports & analytics':'التقارير والتحليلات',
        'Withdrawals':'طلبات السحب', 'Payout methods':'طرق صرف الأرباح', 'Host applications':'طلبات مقدمي البث', 'Agencies':'الوكالات', 'Startup ads':'إعلانات بدء التشغيل',
        'Reports':'البلاغات', 'Short videos':'الفيديوهات القصيرة', 'System settings':'إعدادات النظام', 'Notifications':'الإشعارات', 'Audit logs':'سجل التدقيق', 'Access control':'التحكم في الصلاحيات',
        'Operations':'التشغيل', 'Security':'الأمان', 'Sign out':'تسجيل الخروج', 'Independent admin session · API tokens cannot sign in here.':'جلسة إدارة مستقلة · لا يمكن تسجيل الدخول باستخدام رموز API.',
        'Admin security':'أمان الإدارة', 'Admin sign in':'تسجيل دخول الإدارة', 'Administrator':'مدير', 'Account':'الحساب', 'Account details':'تفاصيل الحساب', 'Account security':'أمان الحساب', 'Account status':'حالة الحساب',
        'Active':'نشط', 'Paused':'متوقف مؤقتًا', 'Suspended':'موقوف', 'Disabled':'معطّل', 'Enabled':'مفعّل', 'Pending':'قيد الانتظار', 'Requested':'مطلوب', 'Approved':'تمت الموافقة', 'Rejected':'مرفوض', 'Banned':'محظور',
        'Published':'منشور', 'Draft':'مسودة', 'Archived':'مؤرشف', 'Removed':'محذوف', 'Resolved':'تمت المعالجة', 'Dismissed':'مرفوض', 'Failed':'فشل', 'Captured':'مؤكد', 'Paid':'مدفوع', 'Refunded':'مسترد', 'Private':'خاص', 'Public':'عام', 'Scheduled':'مجدول',
        'Action':'الإجراء', 'actions':'الإجراءات', 'Actor':'المنفذ', 'Admin':'الإدارة', 'Apply':'تطبيق', 'Apply filters':'تطبيق عوامل التصفية', 'Clear':'مسح', 'Search':'بحث', 'Filter':'تصفية', 'Sort':'ترتيب', 'Update':'تحديث', 'Save':'حفظ', 'Save changes':'حفظ التغييرات', 'Cancel':'إلغاء', 'Back':'رجوع', 'Details':'التفاصيل', 'Status':'الحالة', 'Type':'النوع', 'Date':'التاريخ', 'Time':'الوقت', 'Reason':'السبب', 'Description':'الوصف', 'Name':'الاسم', 'Title':'العنوان', 'Message':'الرسالة', 'Amount':'المبلغ', 'Value':'القيمة', 'Country':'الدولة', 'City':'المدينة', 'Language':'اللغة', 'Category':'الفئة', 'State':'الحالة', 'Visibility':'الظهور', 'Duration':'المدة', 'Level':'المستوى', 'Rank':'الترتيب', 'Score':'النتيجة', 'Owner':'المالك', 'Creator':'المنشئ', 'Provider':'مزوّد الخدمة', 'Method':'الطريقة', 'Reference':'المرجع', 'Version':'الإصدار', 'Size':'الحجم', 'Source':'المصدر', 'Preview':'معاينة', 'Progression':'التقدم', 'Unit':'الوحدة', 'Badge':'شارة', 'Asset':'ملف', 'Assets':'الملفات', 'Payload':'البيانات', 'Client':'العميل', 'Subject':'الموضوع', 'Record':'السجل', 'Application':'الطلب', 'Attempts':'المحاولات', 'Member':'عضو', 'Members':'الأعضاء', 'Audience':'الجمهور', 'Participants':'المشاركون', 'Viewers':'المشاهدون', 'Moderator':'مشرف', 'Reporter':'مبلّغ', 'Applicant':'مقدّم الطلب', 'Reason':'السبب', 'Period':'الفترة', 'Direction':'الاتجاه', 'Side':'الطرف', 'Winner':'الفائز', 'Line':'بند', 'Entry':'قيد', 'Entries':'القيود', 'Changes':'التغييرات', 'Before':'قبل', 'After':'بعد', 'From':'من', 'To':'إلى', 'Left':'المتبقي', 'Peak':'الذروة', 'Gross':'الإجمالي', 'Fee':'الرسوم', 'Currency':'العملة', 'Code':'الرمز', 'Key':'المفتاح', 'Order':'الطلب', 'Package':'الباقة', 'Payment':'الدفع', 'Transaction':'المعاملة', 'Wallet':'المحفظة', 'Gift':'هدية', 'Gifts':'الهدايا', 'Host':'مقدم البث', 'Agency':'الوكالة', 'Room':'الغرفة', 'Battle':'المنافسة', 'Video':'الفيديو', 'Report':'البلاغ', 'Request':'الطلب', 'Requests':'الطلبات', 'Role':'الدور', 'Roles':'الأدوار', 'Permission':'صلاحية', 'Permissions':'الصلاحيات', 'Session':'الجلسة', 'Device':'الجهاز', 'Rankings':'الترتيب', 'Level':'المستوى', 'Notification':'الإشعار', 'Notifications':'الإشعارات',
        'Add a gift':'إضافة هدية', 'Add catalog entry':'إضافة عنصر للكتالوج', 'Add category':'إضافة فئة', 'Add reward':'إضافة مكافأة', 'Create a role':'إنشاء دور', 'Create role':'إنشاء دور', 'Create administrator':'إنشاء مدير', 'Create and maintain the existing category records':'إنشاء الفئات الحالية وإدارتها',
        'Approve':'موافقة', 'Reject':'رفض', 'Review':'مراجعة', 'Resolve':'معالجة', 'Dismiss':'تجاهل', 'Verify':'تحقق', 'Verify ownership before hosts can request a withdrawal. Account details are encrypted and are not shown here':'تحقق من الملكية قبل السماح لمقدمي البث بطلب السحب. بيانات الحساب مشفرة ولا تظهر هنا.',
        'Publish':'نشر', 'Publish now':'نشر الآن', 'Hide':'إخفاء', 'Hide from users':'إخفاء عن المستخدمين', 'Remove':'حذف', 'Remove content':'حذف المحتوى', 'Moderate':'إشراف', 'Moderate room':'إدارة الغرفة', 'Suspend room':'إيقاف الغرفة', 'End room':'إنهاء الغرفة', 'Cancel battle':'إلغاء المنافسة', 'Ban from this room':'حظر من هذه الغرفة', 'Kick once':'طرد مرة واحدة', 'Mute microphone':'كتم الميكروفون', 'Unmute microphone':'إلغاء كتم الميكروفون', 'Lift ban':'إلغاء الحظر', 'Open reports':'فتح البلاغات', 'Open private preview':'فتح معاينة خاصة', 'View account':'عرض الحساب', 'Update status':'تحديث الحالة', 'Update host':'تحديث بيانات مقدم البث', 'Update password':'تحديث كلمة المرور', 'Change password':'تغيير كلمة المرور', 'Change admin password':'تغيير كلمة مرور المدير', 'Save profile changes':'حفظ تغييرات الملف الشخصي', 'Save advertisement':'حفظ الإعلان', 'Save permissions':'حفظ الصلاحيات', 'Save roles':'حفظ الأدوار', 'Save financial settings':'حفظ الإعدادات المالية', 'Save feature flags':'حفظ إعدادات الميزات', 'Save level':'حفظ المستوى', 'Save animation metadata':'حفظ بيانات الحركة', 'Save audited status':'حفظ الحالة مع تسجيلها', 'Post ledger adjustment':'تسجيل تعديل في دفتر الحسابات', 'Record decision':'تسجيل القرار', 'Record paid settlement':'تسجيل التسوية المدفوعة', 'Approve for settlement':'الموافقة للتسوية', 'Reject and release hold':'الرفض وإلغاء الحجز', 'Export CSV':'تصدير CSV', 'Apply moderation':'تطبيق إجراء الإشراف', 'Generate new recovery codes':'إنشاء رموز استرداد جديدة', 'Replace recovery codes':'استبدال رموز الاسترداد', 'Set up authenticator':'إعداد تطبيق التحقق', 'Disable authenticator':'تعطيل تطبيق التحقق', 'Confirm new password':'تأكيد كلمة المرور الجديدة', 'Current password':'كلمة المرور الحالية', 'New password':'كلمة المرور الجديدة', 'Initial password':'كلمة المرور الأولية', 'Confirm your current password before setting a new one. New passwords must contain at least 12 characters':'أكّد كلمة المرور الحالية قبل تعيين كلمة جديدة. يجب ألا تقل كلمة المرور الجديدة عن 12 حرفًا.',
        'Find financial records':'البحث في السجلات المالية', 'Find wallet':'البحث عن محفظة', 'Filter rooms':'تصفية الغرف', 'Search accounts, inspect their wallet and moderation history, and apply audited status changes':'ابحث عن الحسابات، وراجع المحفظة وسجل الإشراف، وغيّر الحالة مع تسجيل الإجراء.', 'Search payment orders, provider references, wallet owners, or transaction types':'ابحث برقم طلب الدفع أو مرجع المزوّد أو مالك المحفظة أو نوع المعاملة.',
        'Account identifiers and financial data are not editable from this form. Changes are audited':'لا يمكن تعديل معرّفات الحساب أو بياناته المالية من هذا النموذج. تُسجّل التغييرات للمراجعة.', 'Personal contact data is visible to authorized operators only':'بيانات الاتصال الشخصية متاحة للمشغلين المصرح لهم فقط.', 'Changes require super administrator access and are recorded in the audit log':'تتطلب التغييرات صلاحية المدير الأعلى وتُسجّل في سجل التدقيق.', 'Self changes and granting super administrator are disabled':'تعديل دورك أو منح صلاحية المدير الأعلى غير متاح هنا.', 'The super administrator role is protected from dashboard edits':'دور المدير الأعلى محمي من التعديل عبر اللوحة.',
        'No matching users':'لا يوجد مستخدمون مطابقون', 'No live rooms match this filter':'لا توجد غرف مباشرة تطابق عامل التصفية', 'No live rooms are recorded':'لا توجد غرف مباشرة مسجلة', 'No group rooms found':'لم يتم العثور على غرف جماعية', 'No PK battles found':'لم يتم العثور على منافسات PK', 'No short videos match these filters':'لا توجد فيديوهات قصيرة تطابق عوامل التصفية', 'No reports have been filed':'لم يتم تقديم بلاغات', 'No reports':'لا توجد بلاغات', 'No reports for this video':'لا توجد بلاغات على هذا الفيديو', 'No host applications to review':'لا توجد طلبات مقدمي بث للمراجعة', 'No approved host profiles':'لا توجد ملفات معتمدة لمقدمي البث', 'No pending membership requests':'لا توجد طلبات عضوية معلقة', 'No agency applications':'لا توجد طلبات وكالات', 'No agency members are recorded':'لا يوجد أعضاء مسجلون في الوكالة', 'No agency commissions during this period':'لا توجد عمولات للوكالة خلال هذه الفترة', 'No host earnings are recorded':'لا توجد أرباح مسجلة لمقدمي البث', 'No commissions are recorded':'لا توجد عمولات مسجلة', 'No captured payment records in this period':'لا توجد مدفوعات مؤكدة خلال هذه الفترة', 'No captured payments during this period':'لا توجد مدفوعات مؤكدة خلال هذه الفترة', 'No captured recharge revenue is recorded':'لا توجد إيرادات شحن مؤكدة مسجلة', 'No payment records match these filters':'لا توجد مدفوعات تطابق عوامل التصفية', 'No ledger entries match these filters':'لا توجد قيود في دفتر الحسابات تطابق عوامل التصفية', 'No withdrawal requests':'لا توجد طلبات سحب', 'No payout methods have been submitted':'لم يتم تقديم طرق صرف أرباح', 'No notifications have been delivered':'لم يتم تسليم إشعارات', 'No audit actions found':'لم يتم العثور على إجراءات تدقيق', 'No audited admin activity yet':'لا يوجد نشاط إداري مسجل للمراجعة بعد', 'No roles':'لا توجد أدوار', 'No wallets':'لا توجد محافظ', 'No user levels are configured':'لم يتم إعداد مستويات للمستخدمين', 'No recharge packages are configured':'لم يتم إعداد باقات شحن', 'No categories have been configured':'لم يتم إعداد فئات', 'No catalog items have been created':'لم تتم إضافة عناصر للكتالوج', 'No database settings have been stored yet':'لم تُحفظ إعدادات في قاعدة البيانات بعد', 'No video assets were found':'لم يتم العثور على ملفات فيديو', 'No recorded activity':'لا يوجد نشاط مسجل', 'No registered devices':'لا توجد أجهزة مسجلة', 'No live statistics have been recorded':'لم يتم تسجيل إحصاءات مباشرة', 'No payment activity':'لا يوجد نشاط دفع',
        'Finance controls':'إعدادات المالية', 'Finance investigation':'مراجعة العمليات المالية', 'Finance review':'مراجعة مالية', 'Finance ledger ↗':'دفتر الحسابات ↗', 'Wallet & payments':'المحفظة والمدفوعات', 'Wallet balances':'أرصدة المحافظ', 'Wallet transaction':'معاملة المحفظة', 'Available wallet':'الرصيد المتاح', 'Available / held':'متاح / محجوز', 'Available after':'المتاح بعد العملية', 'Available delta':'تغيّر الرصيد المتاح', 'Held after':'المحجوز بعد العملية', 'Held delta':'تغيّر الرصيد المحجوز', 'Balance after':'الرصيد بعد العملية', 'Debit user wallet':'خصم من محفظة المستخدم', 'Credit from treasury':'إضافة من رصيد المنصة', 'Immutable financial record':'سجل مالي ثابت', 'Entries are immutable. Corrections use compensating transactions':'القيود ثابتة. تُجرى التصحيحات بمعاملات تعويضية.', 'Only catalog prices are used when a gift is sent':'يُستخدم سعر الكتالوج فقط عند إرسال الهدية.', 'Historical gift transactions keep their original price snapshots':'تحتفظ معاملات الهدايا السابقة بنسخة السعر وقت إتمامها.', 'The user wallet and platform treasury receive balanced COIN ledger lines. Credits cannot exceed treasury funds':'تُسجل قيود متوازنة بالعملات لمحفظة المستخدم وخزينة المنصة. لا يمكن أن يتجاوز الرصيد المضاف أموال الخزينة.', 'A captured sandbox transaction is explicitly simulated and does not move real money':'معاملة بيئة الاختبار محاكاة معلنة ولا تنقل أموالًا حقيقية.', 'Production settlement requires a provider adapter and real credentials':'تتطلب التسوية الفعلية ربط مزوّد الدفع ببيانات اعتماد حقيقية.', 'Only a verified settlement creates an external issuance ledger entry. A sandbox settlement does not represent received fiat':'لا يُسجل إصدار خارجي إلا بعد التحقق من التسوية. تسوية بيئة الاختبار لا تعني استلام أموال فعلية.',
        'Host earnings':'أرباح مقدم البث', 'Agency commissions':'عمولات الوكالات', 'Commission earned':'العمولة المكتسبة', 'Commission rate':'نسبة العمولة', 'Commission history':'سجل العمولات', 'Commission and payout quote rules':'قواعد احتساب العمولة والصرف', 'Host coins':'عملات مقدم البث', 'Gross gift value':'إجمالي قيمة الهدايا', 'Gift transfers today':'الهدايا المحولة اليوم', 'Recharge revenue':'إيرادات الشحن', 'Captured payments':'المدفوعات المؤكدة', 'Captured recharge payments':'مدفوعات الشحن المؤكدة', 'Withdrawal queue':'قائمة طلبات السحب', 'Withdrawal requests':'طلبات السحب', 'Withdrawal review':'مراجعة طلبات السحب', 'Approve agency applications and review host membership requests':'اعتمد طلبات الوكالات وراجع عضويات مقدمي البث.',
        'User management':'إدارة المستخدمين', 'Creator operations':'إدارة صناع المحتوى', 'Broadcast operations':'إدارة البث المباشر', 'Community operations':'إدارة المجتمع', 'Partner operations':'إدارة الشركاء', 'Platform controls':'إعدادات المنصة', 'Trust and safety':'الثقة والسلامة', 'Content safety':'سلامة المحتوى', 'Moderation':'الإشراف على المحتوى', 'Moderation history':'سجل إجراءات الإشراف', 'Moderation action':'إجراء إشرافي', 'Moderation reason':'سبب الإجراء', 'Review reports and record a moderation outcome in the audit trail':'راجع البلاغات وسجّل نتيجة الإشراف في سجل التدقيق.', 'Publish, hide or remove a post with a recorded moderation reason':'انشر المنشور أو أخفه أو احذفه مع تسجيل سبب الإشراف.', 'Review video post metadata and set visibility. Source files remain in private storage':'راجع بيانات الفيديو وحدد إمكانية ظهوره. تظل الملفات الأصلية في تخزين خاص.', 'Every status change is written to moderation history and the admin audit log':'يُسجل كل تغيير للحالة في سجل الإشراف وسجل تدقيق الإدارة.',
        'Live operational signals from the Phase 01 database':'مؤشرات التشغيل المباشر من قاعدة بيانات المرحلة الأولى.', 'Financial and platform activity aggregated from the Phase 01 transaction and statistics tables':'ملخص للنشاط المالي ونشاط المنصة من جداول المعاملات والإحصاءات.', 'Recent sessions, posts, gifts, live rooms, and moderation records from Phase 01 tables':'أحدث الجلسات والمنشورات والهدايا والغرف وإجراءات الإشراف من جداول المرحلة الأولى.', 'Database-backed reporting':'تقارير مرتبطة ببيانات قاعدة البيانات', 'Database-backed wallet projections, append-only ledger entries, recharge orders, and payment states':'أرصدة المحافظ وقيود دفتر الحسابات وطلبات الشحن وحالات الدفع مستمدة من قاعدة البيانات.',
        'A fresh room token. User Reason Issued by Expires':'رمز جديد للغرفة. المستخدم، السبب، جهة الإصدار، وتاريخ الانتهاء.', 'Expired bans no longer block joins. Lifting a ban lets the viewer request a fresh room token':'لا تمنع حالات الحظر المنتهية الانضمام. بعد رفع الحظر يمكن للمشاهد طلب رمز جديد للغرفة.', 'Expired bans no longer block joins. Lifting a ban lets the user request a fresh room token':'لا تمنع حالات الحظر المنتهية الانضمام. بعد رفع الحظر يمكن للمستخدم طلب رمز جديد للغرفة.', 'Monitor public and private rooms, host accounts, and active audience counts':'راقب الغرف العامة والخاصة وحسابات مقدمي البث وعدد الجمهور النشط.', 'Live participant lists and room moderation are backed by group_rooms and participant records':'تستند قوائم المشاركين وإجراءات الإشراف إلى سجلات الغرف الجماعية والمشاركين.', 'Participation history, media state, and audited provider removal':'سجل المشاركة وحالة الوسائط وعمليات الإزالة المسجلة لدى المزوّد.',
        'Mobile startup screen':'شاشة بدء تشغيل التطبيق', 'Upload an advertisement':'رفع إعلان', 'Advertisement image':'صورة الإعلان', 'Uploaded startup images':'صور بدء التشغيل المرفوعة', 'Choose the image shown while the app checks the user session and prepares the home screen':'اختر الصورة التي تظهر أثناء التحقق من جلسة المستخدم وتجهيز الصفحة الرئيسية.', 'The app uses the first published image for its language':'يستخدم التطبيق أول صورة منشورة حسب لغة المستخدم.', 'Keep as draft':'حفظ كمسودة', 'Internal title':'عنوان داخلي', 'Display name':'اسم العرض', 'Display order':'ترتيب العرض', 'Dimensions':'الأبعاد', 'Portrait images work best. Use JPG, PNG, or WebP up to 10 MB':'تُفضّل الصور الطولية. استخدم JPG أو PNG أو WebP حتى 10 ميغابايت.',
        'FCM service account':'حساب خدمة Firebase', 'FCM push needs valid Firebase credentials. In-app delivery is stored per user':'تتطلب إشعارات Firebase بيانات اعتماد صالحة. تُحفظ إشعارات التطبيق لكل مستخدم.', 'Compose notification':'إنشاء إشعار', 'Queue notification':'إضافة الإشعار إلى قائمة الإرسال', 'Delivery status':'حالة التسليم', 'delivery attempts':'محاولات التسليم', 'Recorded per registered device':'مسجل لكل جهاز.',
        'Stored non-secret settings':'الإعدادات غير السرية المحفوظة', 'Values come from the system_settings table':'تأتي القيم من جدول إعدادات النظام.', 'User-facing feature toggles':'مفاتيح ميزات المستخدم', 'Changes are stored in system_settings and audited. Turning a feature off rejects new requests with a service-unavailable response':'تُحفظ التغييرات في إعدادات النظام وتُسجل. إيقاف ميزة يمنع الطلبات الجديدة برسالة توضح أن الخدمة غير متاحة.', 'These values apply to new gift settlements and withdrawal requests. Existing snapshots are unchanged':'تُطبق هذه القيم على تسويات الهدايا وطلبات السحب الجديدة فقط. لا تتغير السجلات السابقة.', 'Editable financial rules are stored in Phase 01 system settings and every change is audited':'تُحفظ قواعد المالية في إعدادات المرحلة الأولى ويُسجل كل تغيير.',
        'Security administration':'إدارة الأمان', 'Use a time-based authenticator app to add a second verification step to future admin sign-ins':'استخدم تطبيق تحقق زمني لإضافة خطوة تحقق ثانية عند تسجيل الدخول للإدارة.', 'Authenticator verification is enabled':'التحقق بخطوة إضافية مفعّل.', 'Authenticator verification is disabled':'التحقق بخطوة إضافية معطّل.', 'Add this account to an authenticator app using the provisioning URI or enter the secret manually':'أضف هذا الحساب إلى تطبيق التحقق باستخدام رابط الإعداد أو أدخل المفتاح يدويًا.', 'Do not share this key. The setup expires in 10 minutes':'لا تشارك هذا المفتاح. تنتهي صلاحية الإعداد بعد 10 دقائق.', 'They are shown once and cannot be viewed again':'تظهر هذه الرموز مرة واحدة ولا يمكن عرضها مجددًا.', 'Save these recovery codes now':'احفظ رموز الاسترداد الآن.',
        'Recent account activity':'أحدث نشاط للحساب', 'Recent admin activity':'أحدث نشاط إداري', 'Recent experience ledger':'أحدث قيود الخبرة', 'Recent ledger entries':'أحدث قيود دفتر الحسابات', 'Recent reports':'أحدث البلاغات', 'Recent user notifications':'أحدث إشعارات المستخدمين', 'Recent wallet adjustments':'أحدث تعديلات المحافظ', 'Items that may need attention today':'عناصر قد تحتاج إلى مراجعة اليوم', 'One active user':'مستخدم نشط واحد', 'Active hosts':'مقدمو بث نشطون', 'All active users':'كل المستخدمين النشطين', 'All admins':'كل المديرين', 'All states':'كل الحالات', 'All statuses':'كل الحالات', 'All categories':'كل الفئات', 'All languages':'كل اللغات', 'All contexts':'كل السياقات', 'All payment states':'كل حالات الدفع', 'All room states':'كل حالات الغرف', 'All host states':'كل حالات مقدمي البث', 'All application states':'كل حالات الطلبات', 'All agency states':'كل حالات الوكالات',
        'Arabic':'العربية', 'English':'الإنجليزية', 'Next':'التالي', 'Previous':'السابق', 'Welcome back':'مرحبًا بعودتك', 'Good day':'أهلًا', 'currently active':'نشط حاليًا', 'seconds':'ثانية', 'days':'أيام', 'days':'أيام', 'months':'أشهر', '7 days':'7 أيام', '30 days':'30 يومًا', '90 days':'90 يومًا', '12 characters. Change password':'12 حرفًا. غيّر كلمة المرور', 'Read':'قراءة', 'Update':'تحديث', 'Manage':'إدارة', 'Available':'متاح', 'Added':'تمت الإضافة', 'Created':'تم الإنشاء', 'Updated':'تم التحديث', 'Granted':'تم المنح', 'Assigned':'تم التعيين', 'Joined':'انضم', 'Started':'بدأ', 'Ended':'انتهى', 'Submitted':'تم التقديم', 'Reviewed':'تمت المراجعة', 'Queued':'في قائمة الانتظار', 'Recorded':'تم التسجيل', 'Accepted':'مقبول', 'Terminated':'تم الإنهاء', 'Closed':'مغلق', 'No action':'لا يوجد إجراء', 'Not processed':'لم تتم المعالجة', 'Apply':'تطبيق',
        'Showing – of':'عرض النتائج من أصل', 'Ledger – of':'قيود دفتر الحسابات من أصل', 'Payments – of':'المدفوعات من أصل', 'Reports – of':'البلاغات من أصل', 'Wallets – of':'المحافظ من أصل', 'Viewer sessions – of':'جلسات المشاهدة من أصل'
    };

    const words = {
        access:'الوصول', control:'التحكم', account:'الحساب', accounts:'الحسابات', active:'نشط', action:'إجراء', actions:'إجراءات', actor:'المنفذ', add:'إضافة', admin:'الإدارة', administrator:'المدير', advertisement:'إعلان', advertisements:'إعلانات', after:'بعد', agency:'الوكالة', agencies:'الوكالات', amount:'المبلغ', analytics:'التحليلات', apply:'تطبيق', approve:'موافقة', approved:'معتمد', archive:'أرشفة', archived:'مؤرشف', asset:'ملف', assets:'ملفات', assign:'تعيين', assigned:'مُعيّن', attempt:'محاولة', attempts:'محاولات', audit:'تدقيق', audited:'مسجل', authenticator:'التحقق', available:'متاح', average:'متوسط', back:'رجوع', balance:'الرصيد', ban:'حظر', banned:'محظور', battle:'منافسة', battles:'منافسات', before:'قبل', bonus:'إضافي', broadcast:'بث', camera:'كاميرا', cancel:'إلغاء', captured:'مؤكد', category:'فئة', change:'تغيير', changes:'تغييرات', choose:'اختر', city:'المدينة', client:'العميل', coin:'عملة', coins:'عملات', commission:'عمولة', commissions:'عمولات', community:'المجتمع', confirm:'تأكيد', contact:'اتصال', content:'محتوى', controls:'إعدادات', country:'الدولة', code:'رمز', create:'إنشاء', created:'تم الإنشاء', creator:'صانع المحتوى', current:'الحالي', currency:'العملة', data:'بيانات', database:'قاعدة البيانات', date:'التاريخ', day:'يوم', days:'أيام', debit:'خصم', default:'افتراضي', delete:'حذف', delivery:'التسليم', description:'الوصف', details:'التفاصيل', device:'جهاز', devices:'أجهزة', direction:'الاتجاه', disable:'تعطيل', disabled:'معطّل', dismiss:'تجاهل', display:'عرض', draft:'مسودة', duration:'المدة', earn:'اكسب', earned:'مكتسب', earnings:'الأرباح', edit:'تعديل', email:'البريد الإلكتروني', enabled:'مفعّل', end:'إنهاء', ended:'انتهى', entry:'قيد', entries:'قيود', error:'خطأ', event:'حدث', events:'أحداث', experience:'الخبرة', export:'تصدير', expires:'ينتهي', failed:'فشل', feature:'ميزة', fee:'رسوم', finance:'المالية', financial:'مالي', find:'بحث', filter:'تصفية', from:'من', gift:'هدية', gifts:'هدايا', gross:'إجمالي', group:'جماعي', groups:'مجموعات', held:'محجوز', hide:'إخفاء', history:'سجل', host:'مقدم البث', hosts:'مقدمو البث', id:'معرّف', identity:'الهوية', immutable:'ثابت', inactive:'غير نشط', initial:'أولي', item:'عنصر', items:'عناصر', join:'انضمام', joined:'انضم', key:'مفتاح', language:'اللغة', last:'الأخير', ledger:'دفتر الحسابات', level:'مستوى', levels:'مستويات', lifetime:'إجمالي', line:'بند', live:'مباشر', logged:'مسجل', logs:'سجلات', manage:'إدارة', management:'إدارة', member:'عضو', members:'أعضاء', message:'رسالة', messages:'رسائل', metadata:'بيانات وصفية', method:'طريقة', microphone:'ميكروفون', minimum:'الحد الأدنى', moderation:'إشراف', moderator:'مشرف', month:'شهر', name:'الاسم', new:'جديد', next:'التالي', no:'لا يوجد', notification:'إشعار', notifications:'إشعارات', number:'رقم', order:'طلب', operations:'التشغيل', owner:'المالك', package:'باقة', paid:'مدفوع', participant:'مشارك', participants:'مشاركون', payment:'دفع', payments:'مدفوعات', payout:'صرف', payouts:'عمليات الصرف', peak:'الذروة', permission:'صلاحية', permissions:'صلاحيات', personal:'شخصي', period:'فترة', platform:'المنصة', post:'منشور', posts:'منشورات', previous:'السابق', price:'السعر', private:'خاص', profile:'الملف الشخصي', processing:'قيد المعالجة', production:'الإنتاج', progress:'التقدم', provider:'مزود الخدمة', publish:'نشر', published:'منشور', push:'دفع', queue:'قائمة الانتظار', queued:'في قائمة الانتظار', rank:'ترتيب', ranking:'ترتيب', rankings:'الترتيب', reason:'السبب', record:'سجل', records:'سجلات', recharge:'شحن', recovery:'استرداد', reference:'مرجع', reject:'رفض', rejected:'مرفوض', remove:'حذف', removed:'محذوف', report:'بلاغ', reports:'بلاغات', request:'طلب', requests:'طلبات', resolve:'معالجة', resolved:'تمت المعالجة', reward:'مكافأة', rewards:'مكافآت', review:'مراجعة', reviewed:'تمت المراجعة', role:'دور', roles:'أدوار', room:'غرفة', rooms:'غرف', row:'صف', rows:'صفوف', save:'حفظ', search:'بحث', security:'الأمان', session:'جلسة', sessions:'جلسات', settings:'إعدادات', setup:'إعداد', share:'مشاركة', short:'قصير', show:'عرض', side:'طرف', sign:'تسجيل', size:'حجم', snapshot:'لقطة', sort:'ترتيب', source:'مصدر', speaker:'متحدث', start:'بدء', started:'بدأ', state:'حالة', status:'حالة', statistics:'إحصاءات', stats:'إحصاءات', store:'حفظ', submit:'إرسال', submitted:'تم الإرسال', subject:'موضوع', success:'نجاح', suspend:'إيقاف', suspended:'موقوف', system:'النظام', table:'جدول', threshold:'حد', time:'وقت', title:'عنوان', today:'اليوم', token:'رمز', transaction:'معاملة', transactions:'معاملات', type:'نوع', update:'تحديث', updated:'تم التحديث', upload:'رفع', user:'مستخدم', users:'مستخدمون', value:'قيمة', values:'قيم', verification:'تحقق', verify:'تحقق', version:'إصدار', video:'فيديو', videos:'فيديوهات', view:'عرض', viewer:'مشاهد', viewers:'مشاهدون', visibility:'الظهور', wallet:'محفظة', wallets:'محافظ', warning:'تنبيه', welcome:'مرحبًا', withdrawal:'سحب', withdrawals:'طلبات السحب', workspace:'مساحة العمل', year:'سنة', yes:'نعم', and:'و', the:'', of:'من', to:'إلى', for:'لـ', with:'مع', from:'من', in:'في', by:'بواسطة', on:'على', per:'لكل', from:'من', and:'و', are:'هي', is:'هو', or:'أو', not:'غير', all:'كل', only:'فقط', latest:'الأحدث', recent:'أحدث', active:'نشط', independent:'مستقل', normal:'عادي', separate:'مخصص', securely:'بأمان', securely:'بأمان', securely:'بأمان', fields:'حقول', delta:'التغيير', state:'حالة', today:'اليوم', daily:'يومي', current:'الحالي', future:'قادم', public:'عام', private:'خاص', pending:'معلق', requested:'مطلوب', captured:'مؤكد', immutable:'ثابت', available:'متاح', held:'محجوز', automatic:'تلقائي', manual:'يدوي', successful:'ناجح', failure:'فشل', external:'خارجي', internal:'داخلي', financial:'مالي', platform:'المنصة', actual:'فعلي', actuals:'الفعلي', projected:'تقديري', recorded:'مسجل', registered:'مسجل', verified:'تم التحقق', unknown:'غير معروف', unknowns:'غير معروفة', account:'الحساب', accounts:'الحسابات', administrator:'مدير', administrators:'مديرون', sign:'تسجيل', in:'دخول', out:'خروج', securely:'بأمان', overview:'نظرة عامة', operations:'التشغيل', catalog:'كتالوج', user:'مستخدم', users:'مستخدمون', participant:'مشارك', participants:'مشاركون', captured:'مؤكد', captureds:'مؤكدة', notifications:'إشعارات', analytics:'التحليلات', experience:'الخبرة', hours:'ساعات', seconds:'ثوانٍ', country:'الدولة', countries:'الدول', currency:'العملة', currencies:'العملات', language:'اللغة', languages:'اللغات', application:'طلب', applications:'طلبات', attempt:'محاولة', attempts:'محاولات', moderation:'الإشراف', actions:'إجراءات', report:'بلاغ', reports:'بلاغات', income:'دخل', growth:'نمو', transfers:'تحويلات', active:'نشط', online:'متصل', rooms:'غرف', video:'فيديو', videos:'فيديوهات', identity:'الهوية', verification:'التحقق', welcome:'أهلًا', back:'بعودتك', changes:'تغييرات', protects:'يحمي', while:'أثناء', checks:'يتحقق', prepares:'يجهز', home:'الرئيسية', screen:'الشاشة', first:'الأولى', published:'منشور', image:'صورة', shown:'المعروضة', user:'المستخدم', session:'الجلسة', expires:'تنتهي', after:'بعد', minutes:'دقائق', expires:'تنتهي', future:'المستقبلية', signins:'تسجيلات الدخول', contains:'تحتوي', characters:'حرفًا', current:'الحالية', password:'كلمة المرور', new:'الجديدة', current:'الحالي', uploaded:'مرفوعة', successful:'ناجح', sandbox:'اختبار', transaction:'معاملة', simulated:'محاكاة', does:'لا', move:'تنقل', real:'حقيقية', money:'أموال', values:'القيم', come:'تأتي', table:'جدول', only:'فقط', authorized:'المصرح', operators:'المشغلين', visible:'ظاهرة', given:'الممنوحة', super:'أعلى', protected:'محمي', dashboard:'لوحة الإدارة', edits:'التعديلات', inserted:'مضافة', treasury:'الخزينة', funds:'الأموال', credits:'الأرصدة', cannot:'لا يمكن', exceed:'تتجاوز', user:'المستخدم', roles:'الأدوار', granting:'منح', disabled:'معطل', self:'الذاتي', normal:'عادي', mobile:'الهاتف', token:'رمز', access:'الوصول', here:'هنا', table:'جدول', stored:'محفوظة', Settings:'الإعدادات', settings:'الإعدادات', auditor:'مدقق', moderation:'الإشراف', operator:'مشغل', operators:'المشغلين', contact:'الاتصال', personal:'الشخصية', data:'البيانات', shown:'معروضة', records:'السجلات', application:'الطلب', applications:'الطلبات'
    };

    Object.assign(words, {
        a:'', an:'', the:'', and:'و', or:'أو', are:'هي', is:'هو', was:'كان', were:'كانوا',
        can:'يمكن', cannot:'لا يمكن', lets:'يسمح', accepts:'يقبل', accept:'قبول', requires:'يتطلب',
        require:'يتطلب', required:'مطلوب', use:'استخدم', uses:'يستخدم', used:'مستخدم', remain:'تظل',
        remains:'تظل', unchanged:'دون تغيير', fresh:'جديد', only:'فقط', when:'عندما', while:'أثناء',
        once:'مرة', each:'كل', every:'كل', after:'بعد', before:'قبل', during:'أثناء', within:'خلال',
        through:'من خلال', from:'من', to:'إلى', with:'مع', for:'لـ', in:'في', by:'بواسطة', on:'على',
        about:'حول', all:'كل', latest:'الأحدث', recent:'أحدث', future:'مستقبلية', actual:'فعلي',
        actuals:'الفعلية', projected:'تقديري', current:'الحالي', current:'الحالي', saved:'محفوظ',
        stored:'محفوظ', recorded:'مسجل', verified:'تم التحقق', approved:'معتمد', rejected:'مرفوض',
        accepted:'مقبول', completed:'مكتمل', valid:'صالح', invalid:'غير صالح', real:'حقيقي',
        simulated:'محاكاة', sandbox:'اختبار', external:'خارجي', internal:'داخلي', private:'خاص',
        public:'عام', financial:'مالي', personal:'شخصي', registered:'مسجل', authorized:'مصرح',
        operators:'المشغلون', editable:'قابل للتعديل', encrypted:'مشفّر', visible:'ظاهر',
        remains:'تظل', image:'صورة', shown:'المعروضة', checks:'يتحقق', prepares:'يجهز',
        home:'الرئيسية', screen:'الشاشة', session:'الجلسة', expires:'تنتهي', minutes:'دقائق',
        contains:'يحتوي', characters:'حرفًا', password:'كلمة المرور', identifiers:'المعرّفات',
        form:'النموذج', changes:'التغييرات', audited:'مسجلة للمراجعة', activations:'التفعيلات',
        membership:'العضوية', memberships:'العضويات', owner:'المالك', pool:'مجموعة', applied:'المطبق',
        revenue:'الإيرادات', share:'الحصة', ends:'ينهي', status:'الحالة', stats:'الإحصاءات',
        database:'قاعدة البيانات', reporting:'التقارير', aggregated:'مجمّع', statistics:'الإحصاءات',
        hourly:'بالساعة', daily:'يومي', weekly:'أسبوعي', monthly:'شهري', grouped:'مجمّع',
        immutable:'ثابت', entries:'قيود', compensating:'تعويضية', corrections:'التصحيحات',
        balanced:'متوازنة', treasury:'الخزينة', funds:'الأموال', exceed:'تتجاوز', fiat:'نقدية',
        adapter:'موصل', credentials:'بيانات الاعتماد', firebase:'Firebase', devices:'الأجهزة',
        attempts:'المحاولات', delivered:'تم التسليم', delivery:'التسليم', queue:'قائمة الانتظار',
        captured:'مؤكد', capture:'تحصيل', issuance:'إصدار', settlement:'تسوية', settled:'تمت التسوية',
        snapshot:'نسخة محفوظة', snapshots:'نسخ محفوظة', history:'السجل', raw:'الأصلية',
        intentionally:'عن قصد', excluded:'مستبعدة', exposing:'كشف', payload:'البيانات',
        submitted:'مقدم', documents:'المستندات', threshold:'الحد', thresholds:'الحدود',
        configured:'مُعد', first:'الأول', language:'اللغة', title:'العنوان', titlecase:'العنوان',
        mode:'الوضع', local:'محلي', production:'الإنتاج', testing:'الاختبار', staging:'ما قبل الإنتاج',
        previous:'السابق', next:'التالي', showing:'عرض', results:'نتيجة', total:'الإجمالي',
        users:'المستخدمون', hosts:'مقدمو البث', agencies:'الوكالات', members:'الأعضاء',
        participant:'مشارك', participants:'المشاركون', viewer:'مشاهد', viewers:'المشاهدون',
        reports:'البلاغات', report:'بلاغ', rewards:'المكافآت', commissions:'العمولات',
        categories:'الفئات', applications:'الطلبات', rooms:'الغرف', videos:'الفيديوهات',
        transactions:'المعاملات', notifications:'الإشعارات', sessions:'الجلسات',
        balance:'الرصيد', adjustment:'تعديل', adjustments:'تعديلات', payout:'صرف', withdrawal:'سحب',
        withdrawals:'طلبات السحب', recharge:'شحن', earnings:'الأرباح', growth:'النمو',
        audit:'التدقيق', logs:'السجلات', security:'الأمان', control:'التحكم', access:'الوصول',
        operations:'التشغيل', workspace:'مساحة العمل', overview:'نظرة عامة', catalog:'الكتالوج',
        assets:'الملفات', metadata:'البيانات الوصفية', rank:'الترتيب', ranks:'الترتيب',
        package:'باقة', packages:'باقات', price:'السعر', prices:'الأسعار', coins:'العملات',
        payment:'الدفع', payments:'المدفوعات', transaction:'المعاملة', wallet:'المحفظة',
        provider:'المزوّد', country:'الدولة', countries:'الدول', region:'المنطقة', city:'المدينة',
        language:'اللغة', languages:'اللغات', contact:'الاتصال', email:'البريد الإلكتروني',
        phone:'الهاتف', username:'اسم المستخدم', identifier:'المعرّف', account:'الحساب',
        role:'الدور', roles:'الأدوار', grants:'الصلاحيات الممنوحة', administrator:'مدير',
        super:'أعلى', protected:'محمي', dashboard:'لوحة الإدارة', edits:'التعديلات',
        app:'التطبيق', mobile:'الهاتف', api:'API', tokens:'الرموز', secrets:'الأسرار',
        user:'مستخدم', platform:'المنصة', startup:'بدء التشغيل', advertisement:'إعلان',
        image:'صورة', upload:'رفع', image:'الصورة', privacy:'الخصوصية', visibility:'الظهور',
        content:'المحتوى', moderation:'الإشراف', reason:'السبب', outcome:'النتيجة',
        remove:'حذف', removal:'الإزالة', viewer:'المشاهد', user:'المستخدم',
        superadministrator:'المدير الأعلى', superadmin:'المدير الأعلى'
    });
    Object.assign(words, {
        above:'أعلاه', acceptance:'قبول', accountability:'المساءلة', across:'على مستوى',
        activates:'يفعّل', activity:'النشاط', added:'مضاف', additive:'إضافي', administration:'الإدارة',
        admins:'المديرون', ads:'الإعلانات', again:'مجددا', against:'ضد', amounts:'المبالغ',
        animation:'الحركة', append:'إلحاق', applicant:'مقدم الطلب', appointed:'مُعيّن',
        approval:'الموافقة', assignment:'التعيين', assignments:'التعيينات', associated:'المرتبطة',
        attention:'الاهتمام', audience:'الجمهور', audio:'الصوت', backed:'المستند إلى',
        backend:'الخلفي', badge:'شارة', balances:'الأرصدة', bans:'حالات الحظر', based:'المستند إلى',
        basis:'أساس', begin:'بدء', bio:'نبذة', block:'حظر', bucket:'فئة', buckets:'فئات',
        calculated:'محسوب', cancellation:'الإلغاء', capacity:'السعة', caption:'الوصف',
        captures:'عمليات التحصيل', case:'حالة', catalogue:'الكتالوج', challenge:'طلب التحقق',
        changed:'تم تغييره', changing:'تغيير', channel:'قناة', character:'حرف', codes:'الرموز',
        competition:'المنافسة', compose:'إنشاء', contain:'تحتوي', context:'السياق',
        contexts:'السياقات', count:'عدد', counts:'الأعداد', creates:'ينشئ', credit:'إضافة رصيد',
        currently:'حاليًا', decision:'القرار', deltas:'التغيّرات', design:'التصميم',
        digit:'رقم', dimensions:'الأبعاد', directory:'القائمة', disbursement:'الصرف',
        displayed:'المعروض', disputed:'متنازع عليه', document:'المستند', dropdown:'القائمة المنسدلة',
        economy:'الاقتصاد الافتراضي', element:'عنصر', elements:'عناصر', enable:'تفعيل',
        enabling:'التفعيل', english:'الإنجليزية', enter:'أدخل', existing:'الحالي', expire:'تنتهي',
        expired:'منتهٍ', explicitly:'بوضوح', facing:'الموجهة', filed:'المقدمة', files:'الملفات',
        filters:'عوامل التصفية', flags:'المفاتيح', follow:'متابعة', found:'تم العثور',
        frame:'إطار', fulfilled:'مكتمل', fulfillment:'الإتمام', gateway:'بوابة الدفع',
        generate:'إنشاء', good:'جيد', granted:'ممنوح', hashes:'البصمات المشفرة',
        historical:'السابق', hold:'حجز', holder:'صاحب الحساب', hosted:'المستضافة',
        icon:'أيقونة', idempotency:'منع التكرار', ids:'المعرّفات', images:'الصور',
        inbox:'صندوق الوارد', includes:'يتضمن', independently:'بشكل مستقل', information:'المعلومات',
        inspect:'مراجعة', investigation:'التحقيق', issued:'صادر', joins:'ينضم',
        keep:'احتفظ', kept:'المحفوظة', keys:'المفاتيح', kick:'طرد', label:'التسمية',
        least:'على الأقل', legal:'القانوني', lift:'رفع', lifting:'رفع', lines:'القيود',
        link:'رابط', links:'روابط', listener:'مستمع', lists:'القوائم', locked:'مقفل',
        longer:'بعد الآن', log:'سجل', made:'أُجري', maintain:'إدارة', managed:'مُدار',
        manually:'يدويًا', match:'تطابق', matches:'تطابق', matching:'مطابق', means:'يعني',
        media:'الوسائط', messaging:'المراسلة', methods:'الطرق', moderate:'إشراف',
        moderators:'المشرفون', monitor:'مراقبة', must:'يجب', mute:'كتم', muted:'مكتوم',
        native:'أصلي', need:'يحتاج', needs:'يتطلب', never:'أبدًا', non:'غير',
        note:'ملاحظة', notice:'تنبيه', now:'الآن', off:'إيقاف', onboarding:'الانضمام',
        one:'واحد', open:'فتح', operational:'تشغيلي', optional:'اختياري', orders:'الطلبات',
        original:'الأصلي', outside:'خارج', own:'الخاصة بك', ownership:'الملكية',
        page:'صفحة', participation:'المشاركة', partner:'الشريك', passwords:'كلمات المرور',
        paused:'متوقف مؤقتًا', people:'الأشخاص', permitted:'المسموح', pipeline:'مسار المعالجة',
        points:'النقاط', portrait:'طولي', posted:'المسجلة', preferences:'التفضيلات',
        prevent:'منع', preview:'معاينة', process:'معالجة', processed:'تمت المعالجة',
        product:'المنتج', profiles:'الملفات الشخصية', projections:'التقديرات', provision:'إنشاء',
        provisioned:'تم إعداده', provisioning:'إعداد', publication:'النشر', quote:'احتساب',
        rate:'النسبة', read:'قراءة', receive:'استلام', received:'مستلم', recoverycode:'رمز استرداد',
        references:'المراجع', refunded:'مسترد', registrations:'التسجيلات', rejects:'يرفض',
        relative:'نسبي', release:'إلغاء الحجز', renderer:'أداة العرض', replace:'استبدال',
        replacement:'الاستبدال', reported:'تم الإبلاغ', reporter:'مقدم البلاغ',
        represent:'يمثل', resolving:'معالجة', response:'استجابة', retain:'يحتفظ',
        rules:'القواعد', safety:'السلامة', seat:'مقعد', seats:'المقاعد', secret:'المفتاح السري',
        secure:'آمن', seen:'شوهد', send:'إرسال', sent:'تم الإرسال', separately:'بشكل منفصل',
        service:'الخدمة', services:'الخدمات', set:'تعيين', setting:'إعداد', settlements:'التسويات',
        shared:'المشترك', signals:'المؤشرات', simulations:'المحاكاة', single:'واحد',
        six:'ستة', slug:'المعرّف النصي', speakers:'المتحدثون', split:'التقسيم',
        sprite:'ملف الحركة', stay:'يبقى', stays:'تبقى', step:'خطوة', storage:'التخزين',
        streaming:'البث', string:'نص', succeed:'ينجح', sum:'الإجمالي', summary:'الملخص',
        support:'الدعم', tables:'الجداول', target:'الهدف', terminated:'منتهٍ',
        that:'ذلك', their:'الخاصة بهم', these:'هذه', they:'هم', this:'هذا',
        toggles:'مفاتيح التشغيل', totals:'الإجماليات', tracing:'التتبع', trail:'السجل',
        trust:'الثقة', trusted:'موثوق', turning:'إيقاف', types:'الأنواع', unavailable:'غير متاح',
        unique:'فريد', units:'الوحدات', unmute:'إلغاء الكتم', unused:'غير مستخدم',
        uri:'رابط الإعداد', url:'رابط', using:'باستخدام', viewed:'تمت مشاهدته',
        virtual:'افتراضي', waiting:'قيد الانتظار', watch:'مشاهدة', will:'سوف',
        without:'دون', workflow:'إجراءات العمل', writes:'يسجل', written:'مسجل',
        yet:'بعد', your:'الخاص بك', "owner's":'المالك', "host's":'مقدم البث'
    });

    Object.assign(phrases, {
        'No active participants':'لا يوجد مشاركون نشطون',
        'No co-hosts or moderators are assigned':'لم يتم تعيين مضيفين مشاركين أو مشرفين',
        'No participant bans are recorded':'لا توجد حالات حظر مسجلة للمشاركين',
        'No participant history is recorded':'لا يوجد سجل للمشاركين',
        'No room roles are configured':'لم يتم إعداد أدوار للغرفة',
        'No room events are recorded':'لا توجد أحداث مسجلة للغرفة',
        'No rewards are recorded':'لا توجد مكافآت مسجلة',
        'No experience events are recorded':'لا توجد أحداث خبرة مسجلة',
        'No audience sessions':'لا توجد جلسات مشاهدة',
        'No pending requests':'لا توجد طلبات معلقة',
        'Experience':'الخبرة',
        'Consent':'الموافقة',
        'Recorded':'مسجلة',
        'Not recorded':'غير مسجلة',
        'Selfie':'صورة التحقق',
        'View selfie':'عرض صورة التحقق',
        'Restricted':'مقيّد الصلاحية',
        'Not provided':'غير مرفقة',
        'Login screen background':'خلفية شاشة تسجيل الدخول',
        'Upload the full-screen photo used behind the mobile app sign-in page. JPG, PNG, or WebP up to 10 MB.':'ارفع الصورة التي ستظهر خلف شاشة دخول التطبيق. الصيغ المتاحة JPG وPNG وWebP حتى 10 ميغابايت.',
        'No login photo is set yet. The app will show its branded color fallback until you upload one.':'لم تُحدد صورة للدخول بعد. سيعرض التطبيق خلفية ألوانه إلى أن ترفع صورة.',
        'Current login background. Upload a new image to replace it.':'خلفية الدخول الحالية. ارفع صورة جديدة لاستبدالها.',
        'Background image':'صورة الخلفية',
        'Save login background':'حفظ خلفية تسجيل الدخول',
        'Back to users':'العودة إلى قائمة المستخدمين',
        'Back to rooms':'العودة إلى قائمة الغرف',
        'Back to battles':'العودة إلى قائمة المنافسات',
        'Back to videos':'العودة إلى قائمة الفيديوهات',
        'Back to finance':'العودة إلى المالية',
        'Back to hosts':'العودة إلى مقدمي البث',
        'Back to agencies':'العودة إلى الوكالات'
    });
    Object.assign(words, {
        a:'', an:'', as:'كـ', at:'في', be:'يكون', been:'تم', best:'الأفضل', check:'تحقق',
        clear:'مسح', closed:'مغلق', command:'أمر', do:'قم بـ', have:'لديهم', five:'خمس',
        max:'أقصى', min:'أدنى', may:'قد', left:'متبقٍ', owners:'الملاك', phase:'المرحلة',
        progression:'التقدم', refused:'مرفوض', score:'النتيجة', scores:'النتائج', second:'ثانية',
        server:'الخادم', states:'الحالات', statuses:'الحالات', unit:'الوحدة', up:'أعلى',
        verifying:'التحقق', via:'عبر', winner:'الفائز', work:'العمل',
        "account's":'الحساب', "host's":'مقدم البث', "owner's":'المالك',
        "host’s":'مقدم البث', "owner’s":'المالك', "its":'الخاصة به', "it's":'الخاصة به',
        has:'لديه', it:'هو', co:'مشارك', path:'المسار', payloads:'البيانات',
        ar:'العربية', mfa:'التحقق الثنائي', ins:'دخول', ms:'مللي ثانية'
    });

    const normalize = (value) => value.replace(/\s+/g, ' ').trim();
    const translate = (value) => {
        const trimmed = normalize(value);
        if (!trimmed) return value;
        if (phrases[trimmed]) return value.replace(trimmed, phrases[trimmed]);
        const converted = trimmed.replace(/\b[A-Za-z]+(?:['’][A-Za-z]+)?\b/g, (word) => {
            const lower = word.toLowerCase();
            if (words[lower] === undefined) return word;
            return words[lower];
        });
        return value.replace(trimmed, converted);
    };

    const localize = () => {
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
            acceptNode(node) {
                const parent = node.parentElement;
                if (!parent || parent.closest('script,style,noscript,code,pre,textarea,[data-no-translate]')) return NodeFilter.FILTER_REJECT;
                return NodeFilter.FILTER_ACCEPT;
            }
        });
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach((node) => { node.nodeValue = translate(node.nodeValue); });

        document.querySelectorAll('input[placeholder],textarea[placeholder],button[aria-label],a[aria-label],[title],[alt],[data-confirm]').forEach((element) => {
            ['placeholder', 'aria-label', 'title', 'alt', 'data-confirm'].forEach((attribute) => {
                if (element.hasAttribute(attribute)) element.setAttribute(attribute, translate(element.getAttribute(attribute)));
            });
        });
        document.documentElement.lang = 'ar';
        document.documentElement.dir = 'rtl';
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', localize, { once: true });
    else localize();
})();
