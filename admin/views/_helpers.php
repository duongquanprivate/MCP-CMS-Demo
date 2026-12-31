<?php
declare(strict_types=1);

/* View helpers shared by the admin templates. */

function icon(string $n): string
{
    $p = [
        'home' => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
        'page' => '<path d="M6 2h9l5 5v15H6zM14 3v5h5M9 13h8M9 17h8"/>',
        'layout' => '<path d="M3 4h18v16H3zM3 9h18M3 15h18"/>',
        'news' => '<path d="M4 5h13v14H6a2 2 0 0 1-2-2zM17 9h3v8a2 2 0 0 1-2 2M8 9h5M8 13h5"/>',
        'jobs' => '<path d="M4 8h16v11H4zM9 8V5h6v3M4 13h16"/>',
        'team' => '<path d="M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 20c0-3.300 2.700-6 6-6s6 2.700 6 6M16 5.500a3 3 0 0 1 0 5.500M18 14.500c1.800.800 3 2.800 3 5.500"/>',
        'ship' => '<path d="M3 15h18l-2.500 5h-13zM6 15V9h12v6M10 9V5h4v4"/>',
        'handshake' => '<path d="M3 12l4-4 5 3 5-3 4 4-9 7z"/>',
        'clock' => '<path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2"/>',
        'inbox' => '<path d="M3 13l3-8h12l3 8v6H3zM3 13h5l1 3h6l1-3h5"/>',
        'image' => '<path d="M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15.500 9.500h.010"/>',
        'gear' => '<path d="M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM19.400 15a1.700 1.700 0 0 0 .300 1.800l.100.100a2 2 0 1 1-2.800 2.800l-.100-.100a1.700 1.700 0 0 0-2.900 1.200V21a2 2 0 1 1-4 0v-.100a1.700 1.700 0 0 0-2.900-1.200l-.100.100a2 2 0 1 1-2.800-2.800l.100-.100A1.700 1.700 0 0 0 3.100 14H3a2 2 0 1 1 0-4h.100a1.700 1.700 0 0 0 1.200-2.900l-.100-.100a2 2 0 1 1 2.800-2.800l.100.100A1.700 1.700 0 0 0 10 3.100V3a2 2 0 1 1 4 0v.100a1.700 1.700 0 0 0 2.900 1.200l.100-.100a2 2 0 1 1 2.800 2.800l-.100.100A1.700 1.700 0 0 0 20.900 10H21a2 2 0 1 1 0 4h-.100a1.700 1.700 0 0 0-1.500 1z"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/>',
        'logout' => '<path d="M15 4h5v16h-5M10 8l-4 4 4 4M6 12h10"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'search' => '<path d="M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-4-4"/>',
        'grip' => '<path d="M9 6h.010M15 6h.010M9 12h.010M15 12h.010M9 18h.010M15 18h.010"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'eye' => '<path d="M2 12s3.500-7 10-7 10 7 10 7-3.500 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/>',
        'key' => '<path d="M15 3a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM10.500 13.500 3 21M6 18l2 2M8 16l2 2"/>',
        'cursor' => '<path d="M5 3l14 7-6 2-2 6zM13 12l6 6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
    ][$n] ?? '';
    return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">' . $p . '</svg>';
}

function time_ago(?string $utc): string
{
    if (!$utc) return '—';
    $d = time() - strtotime($utc . ' UTC');
    if ($d < 60) return 'vừa xong';
    if ($d < 3600) return floor($d / 60) . ' phút trước';
    if ($d < 86400) return floor($d / 3600) . ' giờ trước';
    if ($d < 86400 * 7) return floor($d / 86400) . ' ngày trước';
    return local_time($utc, 'd/m/Y');
}

function local_time(?string $utc, string $fmt = 'd/m/Y H:i'): string
{
    if (!$utc) return '—';
    return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format($fmt);
}

function status_pill(string $s): string
{
    return '<span class="pill pill-' . e($s) . '">' . e(CMS_STATUSES[$s] ?? $s) . '</span>';
}

function section_label(string $s): string
{
    return [
        'header' => 'Header', 'footer' => 'Footer', 'hero' => 'Banner đầu trang', 'why' => 'Tại sao chọn chúng tôi',
        'services' => 'Dịch vụ (slider)', 'history' => 'Lịch sử', 'partners' => 'Đối tác', 'page-hero' => 'Phần mở đầu',
        'story' => 'Câu chuyện', 'waves' => 'Ảnh container', 'timeline' => 'Dòng thời gian', 'ceo' => 'Nhà sáng lập',
        'svc-block' => 'Khối dịch vụ', 'cta-banner' => 'Kêu gọi liên hệ', 'fleet' => 'Đội tàu', 'team-hero' => 'Phần mở đầu',
        'team' => 'Danh sách đội ngũ', 'plain-hero' => 'Phần mở đầu', 'news' => 'Danh sách tin', 'hero-img-page' => 'Banner đầu trang',
        'jobs' => 'Danh sách việc làm', 'contact' => 'Thông tin liên hệ', '' => 'Trợ năng (link bỏ qua menu)',
    ][$s] ?? ucfirst(str_replace('-', ' ', $s));
}

function field_label(array $f): string
{
    if ($f['type'] === 'image') return 'Ảnh';
    if ($f['type'] === 'background') return 'Ảnh nền';
    if ($f['type'] === 'link') return 'Nút / liên kết';
    return ['h1' => 'Tiêu đề chính', 'h2' => 'Tiêu đề', 'h3' => 'Tiêu đề nhỏ', 'h4' => 'Tiêu đề cột', 'strong' => 'Số liệu',
        'button' => 'Nhãn nút', 'label' => 'Nhãn', 'span' => 'Dòng chữ', 'li' => 'Mục danh sách'][$f['tag']] ?? 'Đoạn văn';
}

function img_src(string $v): string
{
    return preg_match('~^https?://~', $v) ? $v : '/' . ltrim($v, '/');
}

/** Image input with preview and a "choose" button that opens the media picker. */
function image_input(string $name, string $value, string $id): string
{
    $prev = $value !== '' ? '<img src="' . e(img_src($value)) . '" alt="">' : '<span>Chưa có ảnh</span>';
    return '<div class="imgfield" data-imgfield>'
        . '<div class="imgprev">' . $prev . '</div>'
        . '<div class="imgctl"><input id="' . e($id) . '" name="' . e($name) . '" value="' . e($value) . '" spellcheck="false" placeholder="assets/… hoặc https://…">'
        . '<button type="button" class="btn btn-sm" data-pick>Chọn ảnh</button></div></div>';
}

function textarea_rows(string $v, int $min = 1): int
{
    return max($min, min(14, substr_count($v, "\n") + 1 + intdiv(mb_strlen($v), 60)));
}
