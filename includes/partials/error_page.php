<?php
/**
 * Stand-alone error page used by abort(). Expects $code, $title, $message.
 * Kept independent of the portal layout so it works even when the session
 * or database is unavailable.
 */
$home = url('index.php');
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($title); ?> | LearnFlow</title>
    <script>try{var t=localStorage.getItem('lf-theme');if(t)document.documentElement.setAttribute('data-theme',t);}catch(e){}</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="<?php echo e(asset('css/tokens.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/base.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/components.css')); ?>">
</head>
<body class="error-body">
    <main class="error-card card">
        <div class="error-code"><?php echo (int) $code; ?></div>
        <h1><?php echo e($title); ?></h1>
        <p><?php echo e($message); ?></p>
        <div class="error-actions">
            <a class="btn btn-ghost" href="javascript:history.back()"><i class="fa-solid fa-arrow-left"></i> Go back</a>
            <a class="btn btn-primary" href="<?php echo e($home); ?>"><i class="fa-solid fa-house"></i> Home</a>
        </div>
    </main>
</body>
</html>
