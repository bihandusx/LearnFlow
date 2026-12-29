<?php
/**
 * Sidebar navigation for every portal, grouped into collapsible sections.
 *
 * Structure:  role => [label, icon, groups => [ [label, icon, items => [...]] ]]
 * Item keys:
 *   href    - project-relative page path (rendered with url())
 *   label   - text shown in the sidebar
 *   icon    - Font Awesome 6 solid icon name (without "fa-")
 *   match   - other pages that should highlight this item (e.g. add/edit forms)
 *   levels  - (Admin only) admin levels allowed to see the item
 *
 * To add a page: create the file in the role folder, then add one line here.
 */

return [

    'Admin' => [
        'label' => 'Admin Portal',
        'icon'  => 'user-shield',
        'groups' => [
            ['label' => 'Overview', 'icon' => 'gauge-high', 'items' => [
                ['href' => 'admin/dashboard.php', 'label' => 'Dashboard', 'icon' => 'gauge-high'],
            ]],
            ['label' => 'People', 'icon' => 'users', 'items' => [
                ['href' => 'admin/students.php', 'label' => 'Students', 'icon' => 'user-graduate', 'match' => ['admin/add_student.php', 'admin/edit_student.php'], 'levels' => ['registrar']],
                ['href' => 'admin/teachers.php', 'label' => 'Teachers', 'icon' => 'chalkboard-user', 'match' => ['admin/add_teacher.php', 'admin/edit_teacher.php'], 'levels' => ['registrar']],
                ['href' => 'admin/coordinators.php', 'label' => 'Coordinators', 'icon' => 'user-tie', 'levels' => ['registrar']],
                ['href' => 'admin/parents.php', 'label' => 'Parents', 'icon' => 'people-roof', 'levels' => ['registrar']],
                ['href' => 'admin/staff.php', 'label' => 'Admin Staff', 'icon' => 'id-badge', 'levels' => []],
            ]],
            ['label' => 'Approvals', 'icon' => 'circle-check', 'items' => [
                ['href' => 'admin/approvals.php', 'label' => 'Approval Queue', 'icon' => 'clipboard-check', 'levels' => ['registrar']],
            ]],
            ['label' => 'Academics', 'icon' => 'building-columns', 'items' => [
                ['href' => 'admin/departments.php', 'label' => 'Departments', 'icon' => 'sitemap', 'levels' => ['registrar']],
                ['href' => 'admin/courses.php', 'label' => 'Courses', 'icon' => 'book-open', 'match' => ['admin/add_course.php', 'admin/edit_course.php'], 'levels' => ['registrar']],
                ['href' => 'admin/classrooms.php', 'label' => 'Classrooms', 'icon' => 'door-open', 'levels' => ['registrar']],
            ]],
            ['label' => 'Finance', 'icon' => 'wallet', 'items' => [
                ['href' => 'admin/payments.php', 'label' => 'Payments', 'icon' => 'money-bill-wave', 'levels' => ['finance_officer']],
                ['href' => 'admin/outstanding_fees.php', 'label' => 'Outstanding Fees', 'icon' => 'file-invoice-dollar', 'levels' => ['finance_officer']],
            ]],
            ['label' => 'Communication', 'icon' => 'bullhorn', 'items' => [
                ['href' => 'admin/announcements.php', 'label' => 'Announcements', 'icon' => 'bullhorn'],
                ['href' => 'admin/messages.php', 'label' => 'Messages', 'icon' => 'envelope'],
            ]],
            ['label' => 'System', 'icon' => 'gears', 'items' => [
                ['href' => 'admin/audit_log.php', 'label' => 'Audit Log', 'icon' => 'clock-rotate-left', 'levels' => []],
                ['href' => 'admin/settings.php', 'label' => 'Settings', 'icon' => 'sliders', 'levels' => []],
            ]],
            ['label' => 'Account', 'icon' => 'user-gear', 'items' => [
                ['href' => 'admin/profile.php', 'label' => 'My Profile', 'icon' => 'user'],
                ['href' => 'admin/change_password.php', 'label' => 'Change Password', 'icon' => 'key'],
            ]],
        ],
    ],

    'AcademicCoordinator' => [
        'label' => 'Coordinator Portal',
        'icon'  => 'user-tie',
        'groups' => [
            ['label' => 'Overview', 'icon' => 'gauge-high', 'items' => [
                ['href' => 'coordinator/dashboard.php', 'label' => 'Dashboard', 'icon' => 'gauge-high'],
            ]],
            ['label' => 'Planning', 'icon' => 'calendar-days', 'items' => [
                ['href' => 'coordinator/academic_terms.php', 'label' => 'Academic Terms', 'icon' => 'calendar'],
                ['href' => 'coordinator/timetable.php', 'label' => 'Timetable', 'icon' => 'calendar-week'],
                ['href' => 'coordinator/exam_schedules.php', 'label' => 'Exam Schedules', 'icon' => 'file-signature'],
            ]],
            ['label' => 'Curriculum', 'icon' => 'book', 'items' => [
                ['href' => 'coordinator/courses.php', 'label' => 'My Courses', 'icon' => 'book-open', 'match' => ['coordinator/course_details.php']],
                ['href' => 'coordinator/batches.php', 'label' => 'Batches & Teachers', 'icon' => 'people-group'],
                ['href' => 'coordinator/learning_outcomes.php', 'label' => 'Learning Outcomes', 'icon' => 'bullseye'],
                ['href' => 'coordinator/question_bank.php', 'label' => 'Question Bank', 'icon' => 'circle-question'],
            ]],
            ['label' => 'Quality Review', 'icon' => 'clipboard-check', 'items' => [
                ['href' => 'coordinator/learning_resources.php', 'label' => 'Resource Approvals', 'icon' => 'folder-open'],
                ['href' => 'coordinator/assignment_reviews.php', 'label' => 'Assignment Review', 'icon' => 'file-lines'],
                ['href' => 'coordinator/recording_reviews.php', 'label' => 'Recording Review', 'icon' => 'video'],
            ]],
            ['label' => 'Monitoring', 'icon' => 'chart-line', 'items' => [
                ['href' => 'coordinator/course_progress.php', 'label' => 'Course Progress', 'icon' => 'bars-progress'],
                ['href' => 'coordinator/attendance_statistics.php', 'label' => 'Attendance', 'icon' => 'calendar-check'],
                ['href' => 'coordinator/teacher_performance.php', 'label' => 'Teacher Performance', 'icon' => 'user-check'],
                ['href' => 'coordinator/student_engagement.php', 'label' => 'Student Engagement', 'icon' => 'users-viewfinder'],
            ]],
            ['label' => 'Reports', 'icon' => 'chart-pie', 'items' => [
                ['href' => 'coordinator/academic_reports.php', 'label' => 'Academic Reports', 'icon' => 'chart-column'],
                ['href' => 'coordinator/institute_performance.php', 'label' => 'Institute Performance', 'icon' => 'chart-pie'],
            ]],
            ['label' => 'Communication', 'icon' => 'comments', 'items' => [
                ['href' => 'coordinator/announcements.php', 'label' => 'Announcements', 'icon' => 'bullhorn'],
                ['href' => 'coordinator/meetings.php', 'label' => 'Parent Meetings', 'icon' => 'handshake'],
                ['href' => 'coordinator/messages.php', 'label' => 'Messages', 'icon' => 'envelope'],
            ]],
            ['label' => 'Account', 'icon' => 'user-gear', 'items' => [
                ['href' => 'coordinator/profile.php', 'label' => 'My Profile', 'icon' => 'user'],
                ['href' => 'coordinator/change_password.php', 'label' => 'Change Password', 'icon' => 'key'],
            ]],
        ],
    ],

    'Teacher' => [
        'label' => 'Teacher Portal',
        'icon'  => 'chalkboard-user',
        'groups' => [
            ['label' => 'Overview', 'icon' => 'gauge-high', 'items' => [
                ['href' => 'teacher/dashboard.php', 'label' => 'Dashboard', 'icon' => 'gauge-high'],
            ]],
            ['label' => 'Teaching', 'icon' => 'book-open-reader', 'items' => [
                ['href' => 'teacher/courses.php', 'label' => 'My Batches', 'icon' => 'book-open'],
                ['href' => 'teacher/modules.php', 'label' => 'Modules', 'icon' => 'layer-group', 'match' => ['teacher/add_module.php', 'teacher/edit_module.php']],
                ['href' => 'teacher/resources.php', 'label' => 'Resources', 'icon' => 'folder-open'],
                ['href' => 'teacher/recordings.php', 'label' => 'Recordings', 'icon' => 'video'],
            ]],
            ['label' => 'Classroom', 'icon' => 'school', 'items' => [
                ['href' => 'teacher/timetable.php', 'label' => 'Timetable', 'icon' => 'calendar-week'],
                ['href' => 'teacher/attendance.php', 'label' => 'Attendance', 'icon' => 'calendar-check'],
                ['href' => 'teacher/students.php', 'label' => 'Students', 'icon' => 'users', 'match' => ['teacher/student_details.php']],
            ]],
            ['label' => 'Assessments', 'icon' => 'list-check', 'items' => [
                ['href' => 'teacher/assignments.php', 'label' => 'Assignments', 'icon' => 'file-lines'],
                ['href' => 'teacher/quizzes.php', 'label' => 'Quizzes', 'icon' => 'square-check'],
                ['href' => 'teacher/grading.php', 'label' => 'Grading', 'icon' => 'marker'],
            ]],
            ['label' => 'Communication', 'icon' => 'comments', 'items' => [
                ['href' => 'teacher/announcements.php', 'label' => 'Announcements', 'icon' => 'bullhorn'],
                ['href' => 'teacher/discussions.php', 'label' => 'Discussions', 'icon' => 'comments'],
                ['href' => 'teacher/messages.php', 'label' => 'Messages', 'icon' => 'envelope'],
                ['href' => 'teacher/meetings.php', 'label' => 'Parent Meetings', 'icon' => 'handshake'],
            ]],
            ['label' => 'Account', 'icon' => 'user-gear', 'items' => [
                ['href' => 'teacher/profile.php', 'label' => 'My Profile', 'icon' => 'user'],
                ['href' => 'teacher/change_password.php', 'label' => 'Change Password', 'icon' => 'key'],
            ]],
        ],
    ],

    'Student' => [
        'label' => 'Student Portal',
        'icon'  => 'user-graduate',
        'groups' => [
            ['label' => 'Overview', 'icon' => 'gauge-high', 'items' => [
                ['href' => 'student/dashboard.php', 'label' => 'Dashboard', 'icon' => 'gauge-high'],
            ]],
            ['label' => 'Learning', 'icon' => 'book-open-reader', 'items' => [
                ['href' => 'student/courses.php', 'label' => 'Courses & Enrolment', 'icon' => 'book-open', 'match' => ['student/course_details.php']],
                ['href' => 'student/materials.php', 'label' => 'Materials', 'icon' => 'folder-open', 'match' => ['student/resource_access.php']],
                ['href' => 'student/tute_store.php', 'label' => 'Tute Store', 'icon' => 'store'],
                ['href' => 'student/schedule.php', 'label' => 'Class Schedule', 'icon' => 'calendar-week'],
                ['href' => 'student/attendance.php', 'label' => 'Attendance', 'icon' => 'calendar-check'],
            ]],
            ['label' => 'Assessments', 'icon' => 'list-check', 'items' => [
                ['href' => 'student/assignments.php', 'label' => 'Assignments', 'icon' => 'file-lines', 'match' => ['student/assignment_details.php', 'student/edit_submission.php']],
                ['href' => 'student/quizzes.php', 'label' => 'Quizzes', 'icon' => 'square-check', 'match' => ['student/quiz_attempt.php']],
                ['href' => 'student/exams.php', 'label' => 'Exams', 'icon' => 'file-signature', 'match' => ['student/exam_attempt.php']],
                ['href' => 'student/grades.php', 'label' => 'Grades', 'icon' => 'chart-simple'],
                ['href' => 'student/progress.php', 'label' => 'Progress', 'icon' => 'chart-line'],
            ]],
            ['label' => 'Communication', 'icon' => 'comments', 'items' => [
                ['href' => 'student/announcements.php', 'label' => 'Announcements', 'icon' => 'bullhorn'],
                ['href' => 'student/discussions.php', 'label' => 'Discussions', 'icon' => 'comments', 'match' => ['student/discussion_details.php', 'student/edit_post.php', 'student/edit_reply.php']],
                ['href' => 'student/notifications.php', 'label' => 'Notifications', 'icon' => 'bell'],
            ]],
            ['label' => 'Finance', 'icon' => 'wallet', 'items' => [
                ['href' => 'student/payments.php', 'label' => 'Payments', 'icon' => 'credit-card'],
                ['href' => 'student/receipts.php', 'label' => 'Receipts', 'icon' => 'receipt'],
            ]],
            ['label' => 'Account', 'icon' => 'user-gear', 'items' => [
                ['href' => 'student/profile.php', 'label' => 'My Profile', 'icon' => 'user'],
                ['href' => 'student/change_password.php', 'label' => 'Change Password', 'icon' => 'key'],
            ]],
        ],
    ],

    'Parent' => [
        'label' => 'Parent Portal',
        'icon'  => 'people-roof',
        'groups' => [
            ['label' => 'Overview', 'icon' => 'gauge-high', 'items' => [
                ['href' => 'parent/dashboard.php', 'label' => 'Dashboard', 'icon' => 'gauge-high'],
            ]],
            ['label' => 'Academics', 'icon' => 'graduation-cap', 'items' => [
                ['href' => 'parent/courses.php', 'label' => 'Courses', 'icon' => 'book-open'],
                ['href' => 'parent/progress.php', 'label' => 'Progress', 'icon' => 'chart-line'],
                ['href' => 'parent/results.php', 'label' => 'Results', 'icon' => 'file-signature'],
                ['href' => 'parent/assignments.php', 'label' => 'Assignments', 'icon' => 'file-lines'],
                ['href' => 'parent/attendance.php', 'label' => 'Attendance', 'icon' => 'calendar-check'],
            ]],
            ['label' => 'Communication', 'icon' => 'comments', 'items' => [
                ['href' => 'parent/announcements.php', 'label' => 'Announcements', 'icon' => 'bullhorn'],
                ['href' => 'parent/contact.php', 'label' => 'Messages', 'icon' => 'envelope'],
                ['href' => 'parent/meetings.php', 'label' => 'Meeting Requests', 'icon' => 'handshake'],
            ]],
            ['label' => 'Finance', 'icon' => 'wallet', 'items' => [
                ['href' => 'parent/payments.php', 'label' => 'Payments', 'icon' => 'credit-card'],
                ['href' => 'parent/receipts.php', 'label' => 'Receipts', 'icon' => 'receipt'],
            ]],
            ['label' => 'Family', 'icon' => 'house-user', 'items' => [
                ['href' => 'parent/children.php', 'label' => 'My Children', 'icon' => 'children'],
                ['href' => 'parent/emergency-contact.php', 'label' => 'Emergency Contacts', 'icon' => 'phone-volume'],
            ]],
            ['label' => 'Account', 'icon' => 'user-gear', 'items' => [
                ['href' => 'parent/profile.php', 'label' => 'My Profile', 'icon' => 'user'],
                ['href' => 'parent/change_password.php', 'label' => 'Change Password', 'icon' => 'key'],
            ]],
        ],
    ],
];
