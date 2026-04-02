<?php

/** @noinspection ALL */
/** @noinspection PhpUndefinedFunctionInspection */
/** @noinspection PhpUndefinedClassInspection */

/**
 * Plugin Name: Custom Notification Bar
 * Description: Hiển thị thanh thông báo phía trên trang khóa học
 * Version: 1.0
 * Author: Sinh viên
 */

// Ngăn truy cập trực tiếp
if (!defined('ABSPATH')) {
    exit;
}

// 1. Thêm CSS cho notification bar
function cnb_enqueue_styles()
{
    wp_enqueue_style(
        'cnb-style',
        plugin_dir_url(__FILE__) . 'assets/style.css',
        array(),
        '1.0'
    );
}
add_action('wp_enqueue_scripts', 'cnb_enqueue_styles');

// 2. Hiển thị notification bar ở đầu trang khóa học
function cnb_display_notification_bar()
{
    // Chỉ hiển thị trên trang khóa học (single post type 'course')
    // Bạn có thể thay 'course' bằng post type thực tế như 'lp_course', 'sfwd-courses', v.v.
    if (!is_singular('lp_course')) {
        return;
    }

    $output = '<div id="cnb-notification-bar">';
    $output .= '<div class="cnb-container">';

    if (is_user_logged_in()) {
        $current_user = wp_get_current_user();
        $user_name = $current_user->display_name;
        $output .= '<span>👋 Chào ' . esc_html($user_name) . ', bạn đã sẵn sàng bắt đầu bài học hôm nay chưa?</span>';
    } else {
        $login_url = wp_login_url(get_permalink());
        $output .= '<span>🔐 Đăng nhập để lưu tiến độ học tập!</span>';
        $output .= ' <a href="' . esc_url($login_url) . '" class="cnb-login-link">Đăng nhập ngay</a>';
    }

    $output .= '</div>';
    $output .= '<button id="cnb-close-btn" aria-label="Đóng thông báo">✖</button>';
    $output .= '</div>';

    // Thêm JavaScript để đóng thanh thông báo (tùy chọn)
    $output .= '
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        var closeBtn = document.getElementById("cnb-close-btn");
        if (closeBtn) {
            closeBtn.addEventListener("click", function() {
                var bar = document.getElementById("cnb-notification-bar");
                if (bar) bar.style.display = "none";
            });
        }
    });
    </script>
    ';

    echo $output;
}
add_action('wp_head', 'cnb_display_notification_bar');

/**
 * Yêu cầu 2: Shortcode thống kê khóa học
 * Usage: [lp_course_info id="151"]
 */
function cnb_course_info_shortcode($atts)
{
    // Lấy ID khóa học từ shortcode attribute
    $atts = shortcode_atts(array(
        'id' => 0,
    ), $atts, 'lp_course_info');

    $course_id = intval($atts['id']);

    if (!$course_id) {
        return '<p style="color: red;">⚠️ Vui lòng nhập ID khóa học. Ví dụ: [lp_course_info id="151"]</p>';
    }

    // Kiểm tra khóa học tồn tại
    $course = get_post($course_id);
    if (!$course || $course->post_type !== 'lp_course') {
        return '<p style="color: red;">⚠️ Không tìm thấy khóa học với ID = ' . $course_id . '</p>';
    }

    // 1. Lấy số lượng bài học (Lessons)
    $lessons = cnb_get_course_lessons_count($course_id);

    // 2. Lấy tổng thời gian dự kiến (Duration)
    $duration = cnb_get_course_duration($course_id);

    // 3. Lấy trạng thái của người dùng hiện tại
    $user_status = cnb_get_user_course_status($course_id);

    // 4. Xây dựng HTML output
    $output = '<div class="cnb-course-info-box">';
    $output .= '<h3>📊 Thống kê khóa học: ' . esc_html(get_the_title($course_id)) . '</h3>';
    $output .= '<ul class="cnb-course-info-list">';
    $output .= '<li>📚 <strong>Số lượng bài học:</strong> ' . $lessons . '</li>';
    $output .= '<li>⏱️ <strong>Tổng thời gian dự kiến:</strong> ' . esc_html($duration) . '</li>';
    $output .= '<li>🎓 <strong>Trạng thái của bạn:</strong> ' . $user_status . '</li>';
    $output .= '</ul>';
    $output .= '</div>';

    return $output;
}
add_shortcode('lp_course_info', 'cnb_course_info_shortcode');

// Hàm lấy số lượng bài học trong khóa học
function cnb_get_course_lessons_count($course_id)
{
    // Dùng WP_Query để đếm bài học thuộc khóa học này
    $lessons_query = new WP_Query(array(
        'post_type'      => 'lp_lesson',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'meta_query'     => array(
            array(
                'key'   => '_lp_course',
                'value' => $course_id,
            ),
        ),
    ));

    $count = $lessons_query->found_posts;

    // Nếu không có meta query, thử lấy từ curriculum (cách khác)
    if ($count === 0) {
        $curriculum = get_post_meta($course_id, '_lp_curriculum', true);
        if (is_array($curriculum)) {
            foreach ($curriculum as $section) {
                if (isset($section['items']) && is_array($section['items'])) {
                    foreach ($section['items'] as $item) {
                        if ($item['type'] === 'lp_lesson') {
                            $count++;
                        }
                    }
                }
            }
        }
    }

    return $count;
}

// Hàm lấy tổng thời gian khóa học
function cnb_get_course_duration($course_id)
{
    // Lấy duration từ meta field của LearnPress
    $duration = get_post_meta($course_id, '_lp_duration', true);

    if (empty($duration)) {
        return 'Chưa cập nhật';
    }

    // Parse duration (ví dụ: "10 week", "30 day", "5 hour")
    $duration_parts = explode(' ', $duration);
    $number = isset($duration_parts[0]) ? $duration_parts[0] : 0;
    $unit = isset($duration_parts[1]) ? $duration_parts[1] : '';

    // Chuyển đơn vị sang tiếng Việt
    $unit_map = array(
        'week'  => 'tuần',
        'day'   => 'ngày',
        'hour'  => 'giờ',
        'minute' => 'phút',
    );

    if (isset($unit_map[$unit])) {
        $unit = $unit_map[$unit];
    }

    return $number . ' ' . $unit;
}

// Hàm lấy trạng thái của user đối với khóa học
function cnb_get_user_course_status($course_id)
{
    if (!is_user_logged_in()) {
        return '🔓 Chưa đăng nhập';
    }

    $user_id = get_current_user_id();

    // Kiểm tra user đã đăng ký khóa học chưa
    // Dùng bảng learnpress_user_items của LearnPress
    global $wpdb;
    $table_name = $wpdb->prefix . 'learnpress_user_items';

    $user_item = $wpdb->get_row($wpdb->prepare(
        "SELECT status FROM {$table_name} 
         WHERE user_id = %d AND item_id = %d AND item_type = 'lp_course'",
        $user_id,
        $course_id
    ));

    if (!$user_item) {
        return '❌ Chưa đăng ký';
    }

    // Kiểm tra trạng thái
    switch ($user_item->status) {
        case 'completed':
            return '✅ Đã hoàn thành';
        case 'enrolled':
            return '📖 Đã đăng ký (đang học)';
        case 'finished':
            return '🏆 Đã hoàn thành';
        default:
            return '📌 ' . ucfirst($user_item->status);
    }
}

// YÊU CẦU 3: TÙY BIẾN STYLE CHO NÚT ENROLL VÀ FINISH COURSE
function cnb_custom_button_styles()
{
    // Chỉ áp dụng trên trang khóa học
    if (!is_singular('lp_course')) {
        return;
    }

    // Màu sắc thương hiệu (có thể thay đổi ở đây)
    $brand_color = '#f39c12';     // Màu cam (thương hiệu)
    $brand_hover = '#e67e22';     // Màu cam đậm khi hover
    // Hoặc dùng màu xanh lá: $brand_color = '#27ae60'; $brand_hover = '#229954';

    $custom_css = "
    <style id='cnb-brand-styles'>
        /* Nút Enroll Course (Ghi danh) */
        .lp-button.enroll-course,
        .lp-button.enroll-button,
        .lp-course-buttons button.enroll-course,
        .course-enroll-button .lp-button,
        .learn-press-course-buttons .enroll-course,
        button[type='submit'].enroll-course {
            background-color: {$brand_color} !important;
            border-color: {$brand_color} !important;
            color: #ffffff !important;
            transition: all 0.3s ease !important;
        }

        .lp-button.enroll-course:hover,
        .lp-button.enroll-button:hover,
        .lp-course-buttons button.enroll-course:hover,
        .course-enroll-button .lp-button:hover,
        .learn-press-course-buttons .enroll-course:hover {
            background-color: {$brand_hover} !important;
            border-color: {$brand_hover} !important;
            color: #ffffff !important;
            transform: translateY(-2px) !important;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2) !important;
        }

        /* Nút Finish Course (Hoàn thành khóa học) */
        .lp-button.finish-course,
        .lp-button.complete-course,
        .learn-press-course-buttons .finish-course,
        button.finish-course {
            background-color: {$brand_color} !important;
            border-color: {$brand_color} !important;
            color: #ffffff !important;
            transition: all 0.3s ease !important;
        }

        .lp-button.finish-course:hover,
        .lp-button.complete-course:hover,
        .learn-press-course-buttons .finish-course:hover {
            background-color: {$brand_hover} !important;
            border-color: {$brand_hover} !important;
            color: #ffffff !important;
            transform: translateY(-2px) !important;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2) !important;
        }

        /* Nút Retake Course (Học lại) */
        .lp-button.retake-course {
            background-color: #3498db !important;
            border-color: #3498db !important;
        }

        .lp-button.retake-course:hover {
            background-color: #2980b9 !important;
            border-color: #2980b9 !important;
        }

        /* Nút đã ghi danh (Disabled/Already Enrolled) */
        .lp-button.enrolled {
            background-color: #95a5a6 !important;
            border-color: #95a5a6 !important;
            cursor: not-allowed !important;
        }

        /* Tùy chỉnh thêm cho các button trong khóa học */
        .learn-press-course-buttons .lp-button {
            font-weight: 600 !important;
            border-radius: 8px !important;
            padding: 12px 24px !important;
            font-size: 16px !important;
        }
    </style>
    ";

    echo $custom_css;
}
add_action('wp_head', 'cnb_custom_button_styles', 100);
