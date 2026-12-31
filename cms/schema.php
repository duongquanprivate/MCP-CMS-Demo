<?php
declare(strict_types=1);

/*
 * Content model. Pages are the existing HTML files (they act as templates);
 * editable spots are marked with data-cms / data-cms-list / data-f by tools/annotate.py.
 */

const CMS_LANGS = ['vi' => 'Tiếng Việt', 'en' => 'English'];

/** All pages: the built-in ones (HTML files) plus the pages added through the CMS (see pages.php). */
function cms_pages(): array
{
    return cms_builtin_pages() + custom_pages();
}
function cms_builtin_pages(): array
{
    return [
        'home'     => ['label' => 'Trang chủ',    'vi' => 'index.html',        'en' => 'en/index.html'],
        'about'    => ['label' => 'Về chúng tôi', 'vi' => 've-chung-toi.html', 'en' => 'en/about-us.html'],
        'services' => ['label' => 'Dịch vụ',      'vi' => 'dich-vu.html',      'en' => 'en/services.html'],
        'fleet'    => ['label' => 'Đội tàu',      'vi' => 'doi-tau.html',      'en' => 'en/our-fleet.html'],
        'team'     => ['label' => 'Đội ngũ',      'vi' => 'doi-ngu.html',      'en' => 'en/team.html'],
        'news'     => ['label' => 'Tin tức',      'vi' => 'tin-tuc.html',      'en' => 'en/news.html'],
        'careers'  => ['label' => 'Tuyển dụng',   'vi' => 'tuyen-dung.html',   'en' => 'en/recruitment.html'],
        'contact'  => ['label' => 'Liên hệ',      'vi' => 'lien-he.html',      'en' => 'en/contact.html'],
    ];
}

/** Find page slug + language for a template file path like "en/news.html". */
function cms_page_for_file(string $file): ?array
{
    foreach (cms_pages() as $slug => $p) {
        foreach (array_keys(CMS_LANGS) as $lang) {
            if ($p[$lang] === $file) return [$slug, $lang];
        }
    }
    return null;
}

/*
 * Field types: text, textarea, richtext (sanitized HTML), image, select, specs (rows "Label | Value"),
 * slug (URL part, made from 'from' when empty, unique), date (YYYY-MM-DD).
 * i18n => true means one value per language.
 * For images, 'alt' names the field used as alt text.
 */
function cms_collections(): array
{
    return [
        'news' => [
            'label' => 'Tin tức', 'singular' => 'bài viết', 'page' => 'news', 'title' => 'title',
            'urls' => ['vi' => '/tin-tuc/', 'en' => '/en/news/'],
            'fields' => [
                'title'           => ['label' => 'Tiêu đề', 'type' => 'text', 'i18n' => true, 'required' => true],
                'body'            => ['label' => 'Nội dung bài viết (trang chi tiết; thẻ tin chỉ hiện vài dòng đầu)', 'type' => 'textarea', 'i18n' => true],
                'content'         => ['label' => 'Nội dung mở rộng (tuỳ chọn, hiện sau nội dung chính)', 'type' => 'richtext', 'i18n' => true],
                'source'          => ['label' => 'Tên trang / nguồn', 'type' => 'text', 'i18n' => true],
                'image'           => ['label' => 'Ảnh bìa', 'type' => 'image', 'alt' => 'image_alt'],
                'image_alt'       => ['label' => 'Mô tả ảnh (alt)', 'type' => 'text', 'i18n' => true],
                'slug'            => ['label' => 'Đường dẫn (slug)', 'type' => 'slug', 'from' => 'title'],
                'date'            => ['label' => 'Ngày đăng', 'type' => 'date'],
                'seo_title'       => ['label' => 'Tiêu đề SEO', 'type' => 'text', 'i18n' => true, 'group' => 'seo'],
                'seo_description' => ['label' => 'Mô tả SEO', 'type' => 'textarea', 'i18n' => true, 'group' => 'seo'],
            ],
        ],
        'jobs' => [
            'label' => 'Tuyển dụng', 'singular' => 'vị trí', 'page' => 'careers', 'title' => 'title',
            'fields' => [
                'title' => ['label' => 'Tên vị trí', 'type' => 'text', 'i18n' => true, 'required' => true],
                'meta'  => ['label' => 'Mức lương / Địa điểm', 'type' => 'text', 'i18n' => true],
            ],
        ],
        'team' => [
            'label' => 'Đội ngũ', 'singular' => 'thành viên', 'page' => 'team', 'title' => 'name',
            'root_attrs' => ['data-dept' => 'dept'],
            'fields' => [
                'name'  => ['label' => 'Họ tên', 'type' => 'text', 'i18n' => true, 'required' => true],
                'role'  => ['label' => 'Chức danh', 'type' => 'text', 'i18n' => true],
                'dept'  => ['label' => 'Phòng ban', 'type' => 'select', 'options' => [
                    'all' => 'Ban lãnh đạo', 'ship' => 'Quản lý tàu', 'fin' => 'Tài chính & Kế toán',
                    'tech' => 'Kỹ thuật Vật tư', 'log' => 'Logistics', 'plan' => 'Kế hoạch Kinh doanh',
                    'it' => 'IT', 'hr' => 'Hành chính nhân sự']],
                'photo' => ['label' => 'Ảnh chân dung', 'type' => 'image', 'alt' => 'name'],
            ],
        ],
        'ships' => [
            'label' => 'Đội tàu', 'singular' => 'tàu', 'page' => 'fleet', 'title' => 'name',
            'fields' => [
                'name'  => ['label' => 'Tên tàu', 'type' => 'text', 'i18n' => true, 'required' => true],
                'kind'  => ['label' => 'Nhóm', 'type' => 'select', 'options' => [
                    'cont' => 'Container Vessels', 'tank' => 'Oils/Chemical Tankers']],
                'specs' => ['label' => 'Thông số (mỗi dòng: Nhãn | Giá trị)', 'type' => 'specs', 'i18n' => true],
                'note'  => ['label' => 'Ghi chú (ẩn nếu để trống)', 'type' => 'text', 'i18n' => true, 'hide_empty' => true],
                'photo' => ['label' => 'Ảnh tàu', 'type' => 'image', 'alt' => 'name'],
            ],
        ],
        'partners' => [
            'label' => 'Đối tác', 'singular' => 'đối tác', 'page' => 'home', 'title' => 'name',
            'fields' => [
                'name' => ['label' => 'Tên đối tác', 'type' => 'text', 'i18n' => true, 'required' => true],
                'logo' => ['label' => 'Logo', 'type' => 'image', 'alt' => 'name'],
            ],
        ],
        'timeline' => [
            'label' => 'Lịch sử phát triển', 'singular' => 'mốc', 'page' => 'about', 'title' => 'year',
            'fields' => [
                'year' => ['label' => 'Năm', 'type' => 'text', 'i18n' => true, 'required' => true],
                'text' => ['label' => 'Nội dung', 'type' => 'textarea', 'i18n' => true],
            ],
        ],
    ];
}

const CMS_STATUSES = ['published' => 'Đã đăng', 'draft' => 'Bản nháp'];
