<?php

if (isset($_POST['theme'])) {

    $theme = $_POST['theme'];

    if (in_array($theme, ['light', 'dark'])) {

        setcookie(
            'royal_theme',
            $theme,
            time() + (86400 * 30),
            '/'
        );

        $_COOKIE['royal_theme'] = $theme;
    }
}

$currentTheme = $_COOKIE['royal_theme'] ?? 'light';