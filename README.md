# ParsiSMS پارسی پیامک، اطلاع‌رسانی پیامکی سفارش‌های ووکامرس
[![Version](https://img.shields.io/wordpress/plugin/v/parsisms)](https://wordpress.org/plugins/parsisms/)
[![Active Installs](https://img.shields.io/wordpress/plugin/installs/parsisms)](https://wordpress.org/plugins/parsisms/)
![WordPress Compatible](https://img.shields.io/badge/WordPress-6.2%2B-green)
![WooCommerce Compatible](https://img.shields.io/badge/WooCommerce-8.0%2B-96588a)
![License](https://img.shields.io/badge/license-GPLv2-blue)
[![WordPress Plugin Downloads](https://img.shields.io/wordpress/plugin/dt/parsisms.svg)](https://wordpress.org/plugins/parsisms/)
![PHP Version](https://img.shields.io/badge/PHP-7.4%2B-purple)

**دریافت افزونه از وردپرس:** [https://fa.wordpress.org/plugins/parsisms](https://fa.wordpress.org/plugins/parsisms/)

پارسی پیامک افزونه‌ای رایگان برای ارسال پیامک سفارش‌های ووکامرس از طریق پنل‌های پیامکی ایرانی است. پیامک‌ها با پترن (قالب تأییدشده) ارسال می‌شوند. سرویس‌دهنده‌های ایرانی پیامک‌های خدماتی را همین‌طور می‌فرستند و برای این کار به خط خدماتی نیاز ندارید.
همه‌چیز در یک صفحه تنظیم می‌شود: پنل خود را انتخاب کنید، کلید API یا نام کاربری و رمزش را وارد کنید و برای هر پیامک قالبش را انتخاب کنید. افزونه متغیرهای داخل قالب را خودش پیدا می‌کند، پیشنهاد می‌دهد در هر کدام چه چیزی قرار بگیرد و پیش‌نمایش پیامک را با آخرین سفارش فروشگاه نشان می‌دهد.

## چرا پارسی پیامک؟
بیشتر افزونه‌های پیامک ووکامرس صفحه‌های تنظیمات شلوغ دارند و برای هر پنل باید فرمت متفاوتی را یاد بگیرید. پارسی پیامک برای این ساخته شده که راه‌اندازی پیامک سفارش چند دقیقه طول بکشد و بعد از آن نیازی به فکر کردن درباره‌اش نباشد.

### سبک و سریع، بدون سنگین کردن سایت
برخلاف بسیاری از افزونه‌های پیامک، پارسی پیامک سایت و وردپرس شما را سنگین نمی‌کند. از روز اول عملکرد در اولویت توسعه بوده و افزونه با روش‌های جدید و استاندارد وردپرس نوشته شده است:

- **هیچ باری روی صفحه‌های سایت نیست:** افزونه هیچ فایل CSS یا جاوااسکریپتی در سایت بارگذاری نمی‌کند و بازدیدکننده‌ها اصلاً متوجه حضورش نمی‌شوند. فایل‌هایش فقط در صفحهٔ تنظیمات خودش و صفحهٔ سفارش در پیشخوان بارگذاری می‌شوند.
- **خرید مشتری منتظر پیامک نمی‌ماند:** پیامک‌ها در پس‌زمینه با Action Scheduler (که همراه ووکامرس نصب است) ارسال می‌شوند. اگر پنل پیامک کند باشد یا قطع شود، تکمیل سفارش کند نمی‌شود.
- **جدول جداگانه برای لاگ‌ها:** لاگ پیامک‌ها در جدول اختصاصی خود افزونه ذخیره می‌شود، نه در جدول‌های اصلی وردپرس، و لاگ‌های قدیمی‌تر از ۹۰ روز خودکار پاک می‌شوند تا دیتابیس بزرگ نشود.
- **درخواست کم به پنل:** لیست قالب‌ها و اعتبار پنل کش می‌شوند و فقط وقتی لازم است دوباره از پنل گرفته می‌شوند.
- **کد سبک و امروزی:** جاوااسکریپت بدون jQuery و هر کتابخانهٔ دیگری نوشته شده، کوئری‌ها آماده‌سازی‌شده‌اند و افزونه با HPOS ووکامرس سازگار است.

### رایگان، متن‌باز و همیشه در حال توسعه
پارسی پیامک **کاملاً رایگان و متن‌باز** است و برای همیشه رایگان می‌ماند؛ نسخهٔ پولی، قفل امکانات یا هزینهٔ پنهانی وجود ندارد.

- **کد شفاف:** تمام کد افزونه در همین مخزن در دسترس است و هر کسی می‌تواند ببیند پیامک‌ها چطور و با چه اطلاعاتی ارسال می‌شوند.
- **امنیت جدی گرفته می‌شود:** کلیدها و رمزهای پنل در لاگ‌ها ذخیره نمی‌شوند و گزارش‌های امنیتی بررسی و در اسرع وقت در نسخهٔ جدید رفع می‌شوند.
- **توسعهٔ مداوم توسط جامعه:** پارسی پیامک توسط تیم وردپرس پارسی نگهداری می‌شود. پنل‌های جدید اضافه می‌شوند و تغییرات API سرویس‌دهنده‌ها پیگیری می‌شود.

### مهم‌ترین مزایای افزونه
- راه‌اندازی در یک صفحه، بدون تنظیمات اضافه
- ارسال در پس‌زمینه با Action Scheduler؛ تکمیل خرید هیچ‌وقت منتظر پنل پیامک نمی‌ماند
- تلاش دوباره به‌صورت خودکار اگر اتصال به پنل قطع باشد
- هر پیامک برای هر سفارش فقط یک بار ارسال می‌شود و پیامک تکراری فرستاده نمی‌شود
- سازگار با HPOS (ذخیره‌سازی سفارش با کارایی بالا)
- رابط کاربری ساده و کاملاً فارسی
- قابلیت توسعه با هوک‌ها برای برنامه‌نویسان

## ویژگی‌ها
- پیامک به مشتری برای هر وضعیت سفارش، از جمله وضعیت‌های سفارشی
- ارسال کد رهگیری مرسوله به مشتری از صفحهٔ سفارش
- پیامک به مدیران فروشگاه (چند شماره) برای سفارش جدید، کم شدن موجودی و تمام شدن موجودی
- ارسال دستی هر پیامک از صفحهٔ سفارش
- تست هر پیامک با اطلاعات واقعی آخرین سفارش یا محصول
- بارگذاری قالب‌های تأییدشده از حساب پنل و پیش‌نمایش زندهٔ پیامک
- ساخت و ویرایش قالب از داخل افزونه با متن آماده برای هر پیامک (کاوه‌نگار، آی‌پی‌پنل، SMS.ir و فراز اس‌ام‌اس)، همراه با نمایش وضعیت بررسی قالب (در انتظار تأیید، تأیید یا رد با دلیل) که خودکار به‌روز می‌شود، و حذف قالب‌های ردشده
- نمایش وضعیت اتصال و اعتبار پنل
- لاگ کامل پیامک‌ها با درخواست و پاسخ خام پنل، جست‌وجو و فیلتر؛ لاگ‌های قدیمی‌تر از ۹۰ روز خودکار پاک می‌شوند

## پنل‌های پشتیبانی‌شده
| پنل | ورود | لیست قالب‌ها | ساخت، ویرایش و حذف قالب |
|---|---|---|---|
| کاوه‌نگار | کلید API | ✓ | ✓ |
| ملی پیامک (خط خدماتی اشتراکی) | نام کاربری و رمز | (متن قالب را وارد می‌کنید) | |
| آی‌پی‌پنل (Edge API) | کلید API (خط ارسال اختیاری) | ✓ | ✓ |
| مدیانا | کلید API (خط ارسال اختیاری) | ✓ | ساخت ✓ (ویرایش و حذف در API نیست) |
| SMS.ir | کلید API | ✓ | ✓ |
| فراز اس‌ام‌اس | کلید API (خط ارسال اختیاری) | ✓ | ✓ |

**پنل‌های دیگر هم به‌زودی اضافه می‌شوند.** اگر پنل شما در این لیست نیست، کافی است از طریق [Issues](https://github.com/wordpress-parsi/parsisms/issues) درخواست بدهید؛ پنل‌های درخواستی خیلی زود به افزونه اضافه می‌شوند.

هر پنل متغیرها را به شکل خودش می‌نویسد: `%token` در کاوه‌نگار، `%name%` در آی‌پی‌پنل، `{{token1}}` در مدیانا، `{0}` در ملی پیامک، `#NAME#` در SMS.ir و `%name%` در فراز اس‌ام‌اس. پارسی پیامک همهٔ این شکل‌ها را می‌شناسد و لازم نیست چیزی از آن‌ها بدانید.

## توسعه مداوم
پارسی پیامک یک پروژهٔ فعال است و پنل‌ها و امکانات جدید مرتب به آن اضافه می‌شوند. برای درخواست پنل جدید یک [Issue](https://github.com/wordpress-parsi/parsisms/issues) باز کنید و اگر لینک مستندات API آن را دارید، بفرستید تا کار سریع‌تر پیش برود.

## مشارکت‌کنندگان
پارسی پیامک حاصل کار همهٔ این افراد است. از همه‌شان ممنونیم 💙

[![مشارکت‌کنندگان پارسی پیامک](https://contrib.rocks/image?repo=wordpress-parsi/parsisms)](https://github.com/wordpress-parsi/parsisms/graphs/contributors)

### شما هم مشارکت کنید
مشارکت در پارسی پیامک برای همه باز است و لازم نیست برنامه‌نویس حرفه‌ای باشید:

- **گزارش مشکل:** اگر پیامکی ارسال نمی‌شود، یک [Issue](https://github.com/wordpress-parsi/parsisms/issues) باز کنید و جزئیات آن پیامک را از بخش لاگ افزونه پیوست کنید. کلید پنل در لاگ ذخیره نمی‌شود، اما شمارهٔ مشتری‌ها را پیش از ارسال پاک کنید.
- **ارسال Pull Request:** رفع یک باگ کوچک، افزودن یک پنل جدید یا به‌روزرسانی یک پنل با API جدید، همه ارزشمند است. [فهرست Pull Requestها](https://github.com/wordpress-parsi/parsisms/pulls) را ببینید.
- **تست با پنل واقعی:** اگر روی یکی از پنل‌ها حساب دارید، تست تغییرات با حساب واقعی یکی از بزرگ‌ترین کمک‌ها به پروژه است.
- **ترجمه و مستندات:** بهبود ترجمه‌ها و راهنمای تنظیم پنل‌ها به کاربران جدید کمک زیادی می‌کند.

> **گزارش آسیب‌پذیری امنیتی:** لطفاً مشکلات امنیتی را به‌صورت عمومی در Issues منتشر نکنید و از طریق [Security Advisory گیت‌هاب](https://github.com/wordpress-parsi/parsisms/security/advisories/new) به‌صورت خصوصی گزارش دهید.


# ParsiSMS - WooCommerce SMS Notifications for Iranian SMS Panels

ParsiSMS is a free and open-source WooCommerce plugin that sends order notifications by SMS through Iranian SMS panels, using approved patterns (templates).

## Requirements
- WordPress 6.2+
- WooCommerce 8.0+
- PHP 7.4+
- An account on one of the supported SMS panels

## Lightweight by Design
Unlike many SMS plugins, ParsiSMS does not slow down your site. Performance has been a priority from the start, and the plugin is written with modern WordPress practices:

- **Nothing loads on your storefront.** No CSS or JavaScript is added to the public site. The plugin's files load only on its own settings page and the order screen.
- **Checkout never waits for an SMS.** Messages are sent in the background with Action Scheduler (bundled with WooCommerce), so a slow or unreachable SMS panel never delays an order.
- **Its own log table.** Logs live in a dedicated table, not in WordPress core tables, and entries older than 90 days are removed automatically.
- **Few requests to the panel.** Template lists and balance are cached and fetched again only when needed.
- **Modern, lean code.** Vanilla JavaScript with no jQuery or other libraries, prepared queries, and HPOS compatibility.

## Supported SMS Panels
- Kavenegar (including creating, editing and deleting rejected templates from the plugin)
- MeliPayamak (shared service line patterns)
- IPPanel (Edge API; sender line optional, IPPanel's shared pattern line by default; including creating, editing and deleting rejected patterns)
- Mediana (sender line optional, Mediana's shared service line by default; pattern list and creating patterns from the plugin)
- SMS.ir (including creating, editing and deleting rejected templates from the plugin)
- Faraz SMS (API key; sender line optional, 90008361 by default; including listing, creating, editing and deleting patterns)

More panels are coming soon. If yours is missing, [open an issue](https://github.com/wordpress-parsi/parsisms/issues) to request it, and it will be added quickly.

## Messages
### Customer
- Any order status, including custom statuses
- Shipment tracking code (sent from the order screen)

### Store managers
- New order
- Low stock
- Out of stock

## Developer Guide

### How to add a custom SMS panel

```php
// 1. Create your gateway class by extending ParsiSMS_Gateway.
class My_SMS_Gateway extends ParsiSMS_Gateway {

	public function id() {
		return 'my-sms';
	}

	public function name() {
		return __( 'My SMS Panel', 'my-plugin' );
	}

	// How values are written in this panel's templates, e.g. %name%.
	public function template_syntax() {
		return array(
			'regex'   => '%([A-Za-z0-9_]+)%',
			'label'   => '%{s}%',
			'numeric' => false,
		);
	}

	// $values: slot => value, e.g. array( 'name' => 'Ali', 'order' => '1024' ).
	public function send_pattern( $phone, $template, array $values ) {
		$result = $this->http(
			'POST',
			'https://api.my-sms.com/send',
			array(
				'headers' => array(
					'Authorization' => $this->credential( 'api_key' ),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array(
					'to'      => $phone,
					'pattern' => $template,
					'values'  => $values,
				) ),
			),
			array( 'to' => $phone, 'pattern' => $template, 'values' => $values ) // Saved in the log.
		);

		$result['ok'] = 200 === $result['code'];
		if ( ! $result['ok'] ) {
			$result['error'] = isset( $result['data']['message'] ) ? $result['data']['message'] : 'HTTP ' . $result['code'];
		}
		unset( $result['data'], $result['code'] );
		return $result;
	}

	// unit: 'toman', 'rial', 'sms' or ''.
	public function balance() {
		return array( 'ok' => true, 'amount' => 0, 'unit' => '', 'error' => '' );
	}
}

// 2. Add it to the list with the `parsisms_gateways` filter.
add_filter( 'parsisms_gateways', function ( $gateways ) {
	$gateways['my-sms'] = 'My_SMS_Gateway';
	return $gateways;
} );
```

By default a gateway asks for one secret field, `api_key`. Override `fields()` for other credentials, and `templates()` with `lists_templates()` to load the panel's template list.

### Hooks

| Filter | What it changes |
|---|---|
| `parsisms_gateways` | Available SMS panels (`id => class`) |
| `parsisms_events` | Messages shown on the Notifications tab |
| `parsisms_variables` | Variables offered for template values |
| `parsisms_variable_values` | Resolved values, with the order or product as the second argument |
| `parsisms_customer_phone` | Customer mobile number for an order |
| `parsisms_normalize_phone` | Normalized mobile number |
| `parsisms_new_order_statuses` | Statuses that count as a new order for the managers' SMS |
| `parsisms_log_retention_days` | How long logs are kept (default 90 days) |

Example: add a custom variable.

```php
add_filter( 'parsisms_variables', function ( $vars ) {
	$vars['national_id'] = array( 'label' => 'National ID', 'context' => 'order', 'spaces' => false );
	return $vars;
} );

add_filter( 'parsisms_variable_values', function ( $values, $object ) {
	if ( $object instanceof WC_Order ) {
		$values['national_id'] = (string) $object->get_meta( '_billing_national_id' );
	}
	return $values;
}, 10, 2 );
```

## Installation
1. Upload and activate **ParsiSMS** via WordPress admin or FTP.
2. Go to WooCommerce → ParsiSMS, choose your SMS panel and enter its credentials.
3. On the Notifications tab, turn on the messages you need and choose a template for each one.

## External Services
ParsiSMS only contacts the SMS panel you choose, and only after you enter your own credentials. See the [plugin page](https://wordpress.org/plugins/parsisms/) for exactly what is sent and each panel's terms.

## License
GNU General Public License v2.0 or later.

## Contributing
ParsiSMS is free, open source and maintained by the WordPress Parsi team together with volunteer contributors. Bug reports, pull requests and tests with real SMS panel accounts are welcome. Please report security issues privately via [GitHub Security Advisories](https://github.com/wordpress-parsi/parsisms/security/advisories/new).

[![Contributors](https://contrib.rocks/image?repo=wordpress-parsi/parsisms)](https://github.com/wordpress-parsi/parsisms/graphs/contributors)

## Author
[wordpress-parsi](https://parsidate.com)
