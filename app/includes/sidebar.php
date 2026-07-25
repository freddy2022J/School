<?php
declare(strict_types=1);
// Expects: $menuItems (array of groups: ['label' => string|null, 'items' => [['label','path'],...]])
//          and $conn (mysqli) in scope, via require from the including page.
$menuItems = $menuItems ?? [];
$currentPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '';

$sidebarActiveUserId = current_user_id();
$sidebarUser = $sidebarActiveUserId > 0 ? get_current_user_basic($conn, $sidebarActiveUserId) : null;
$sidebarRoleName = $sidebarUser !== null ? get_user_role_name($conn, $sidebarActiveUserId) : null;
$sidebarCanViewProfile = $sidebarUser !== null && user_has_permission($conn, $sidebarActiveUserId, 'profile.manage');
$sidebarCanViewSettings = $sidebarUser !== null && user_has_permission($conn, $sidebarActiveUserId, 'settings.view');

$sidebarIcons = [
    'Dashboard' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 12l9-8 9 8"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5V19a1 1 0 0 0 1 1h4v-5h4v5h4a1 1 0 0 0 1-1v-8.5"/>',
    'Users' => '<circle cx="8.5" cy="7.5" r="3"/><circle cx="16" cy="9" r="2.25"/><path stroke-linecap="round" d="M2.75 19c0-3.2 2.6-5.5 5.75-5.5s5.75 2.3 5.75 5.5"/><path stroke-linecap="round" d="M15 14c2.3.2 4 2.1 4 5"/>',
    'Departments' => '<rect x="5" y="3.5" width="10" height="17" rx="1"/><path stroke-linecap="round" d="M8 7h.01M12 7h.01M8 10.5h.01M12 10.5h.01M8 14h.01M12 14h.01"/><path stroke-linecap="round" d="M15 20v-5h4v5"/>',
    'Roles' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/>',
    'Permissions' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><circle cx="12" cy="10.5" r="1.75"/><path stroke-linecap="round" d="M12 12.25V15"/>',
    'Academic Years' => '<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/>',
    'Classes' => '<rect x="4" y="4" width="7" height="7" rx="1.2"/><rect x="13" y="4" width="7" height="7" rx="1.2"/><rect x="4" y="13" width="7" height="7" rx="1.2"/><rect x="13" y="13" width="7" height="7" rx="1.2"/>',
    'Subjects' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 5.5a2 2 0 0 1 2-1.5H12v15H6.5a2 2 0 0 0-2 1.5V5.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 5.5a2 2 0 0 0-2-1.5H12v15h5.5a2 2 0 0 1 2 1.5V5.5Z"/>',
    'Academic Structure' => '<circle cx="12" cy="5" r="2"/><circle cx="6" cy="19" r="2"/><circle cx="18" cy="19" r="2"/><path stroke-linecap="round" d="M12 7v4M12 11l-6 6M12 11l6 6"/>',
    'Timetables' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5V12l3 2"/>',
    'Admissions' => '<circle cx="9" cy="8" r="3.25"/><path stroke-linecap="round" d="M3.5 20c0-3.5 2.5-6 5.5-6s5.5 2.5 5.5 6"/><path stroke-linecap="round" d="M18 8v5M15.5 10.5h5"/>',
    'Students' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5"/>',
    'Parents' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 11.5 12 4l8 7.5"/><path stroke-linecap="round" d="M6 10v9a1 1 0 0 0 1 1h3v-6h4v6h3a1 1 0 0 0 1-1v-9"/>',
    'My Profile' => '<circle cx="12" cy="8.5" r="3.25"/><path stroke-linecap="round" d="M5.5 20c0-3.5 3-6 6.5-6s6.5 2.5 6.5 6"/>',
    'Take Attendance' => '<rect x="6" y="4" width="12" height="16" rx="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 4V3a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v1"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 13 2 2 4-4"/>',
    'Daily Register' => '<path stroke-linecap="round" d="M8 6h12M8 12h12M8 18h12"/><path stroke-linecap="round" d="M4 6h.01M4 12h.01M4 18h.01"/>',
    'Attendance History' => '<circle cx="12" cy="13" r="7.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4l3 2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5 4 6l3 2.5"/>',
    'Attendance Settings' => '<path stroke-linecap="round" d="M4 7h6M14 7h6M4 12h10M18 12h2M4 17h6M14 17h6"/><circle cx="12" cy="7" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="12" cy="17" r="2"/>',
    'Homework' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5h7l3 3v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1Z"/><path stroke-linecap="round" d="M14 3.5V7h3.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m9.5 13.5 4.5-4.5 1.5 1.5-4.5 4.5H9.5v-1.5Z"/>',
    'Learning Materials' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 5.5C10.5 4.3 8.3 3.7 6 3.7A1.2 1.2 0 0 0 4.8 4.9v12.4A1.2 1.2 0 0 0 6 18.5c2.3 0 4.5.6 6 1.8"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 5.5c1.5-1.2 3.7-1.8 6-1.8a1.2 1.2 0 0 1 1.2 1.2v12.4a1.2 1.2 0 0 1-1.2 1.2c-2.3 0-4.5.6-6 1.8V5.5Z"/>',
    'Homework Settings' => '<path stroke-linecap="round" d="M4 7h6M14 7h6M4 12h10M18 12h2M4 17h6M14 17h6"/><circle cx="12" cy="7" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="12" cy="17" r="2"/>',
    'Exams' => '<rect x="5" y="3.5" width="14" height="17" rx="1.5"/><path stroke-linecap="round" d="M8.5 8h7M8.5 11.5h7M8.5 15h4"/>',
    'Exam Types' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 3.5H5a1 1 0 0 0-1 1V10l9.5 9.5a1 1 0 0 0 1.4 0l5.6-5.6a1 1 0 0 0 0-1.4L11 3.5Z"/><circle cx="7.75" cy="7.75" r="1.25"/>',
    'Exam Calendar' => '<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/><circle cx="9" cy="14" r="1"/><circle cx="15" cy="14" r="1"/>',
    'Exam Timetable' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5V12l3 2"/>',
    'Eligibility' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m8.5 12.5 2.3 2.3L15.8 9.5"/>',
    'Exam Settings' => '<path stroke-linecap="round" d="M4 7h6M14 7h6M4 12h10M18 12h2M4 17h6M14 17h6"/><circle cx="12" cy="7" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="12" cy="17" r="2"/>',
    'General Settings' => '<path stroke-linecap="round" d="M4 7h6M14 7h6M4 12h10M18 12h2M4 17h6M14 17h6"/><circle cx="12" cy="7" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="12" cy="17" r="2"/>',
    'School Profile' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V9.5l7-4.5 7 4.5V21"/><path stroke-linecap="round" d="M9.5 21v-5h5v5"/>',
    'Branding' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 3.5a8.5 8.5 0 0 1 0 17"/>',
    'Contacts' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16v12H4z"/><path stroke-linecap="round" stroke-linejoin="round" d="m4 7 8 6 8-6"/>',
    'Address' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 21s7-6.5 7-11.5A7 7 0 0 0 5 9.5C5 14.5 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.25"/>',
    'Academic Settings' => '<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/>',
    'Users & Security' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><circle cx="12" cy="10.5" r="1.75"/><path stroke-linecap="round" d="M12 12.25V15"/>',
    'Language' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 5.5a2 2 0 0 1 2-1.5H12v15H6.5a2 2 0 0 0-2 1.5V5.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 5.5a2 2 0 0 0-2-1.5H12v15h5.5a2 2 0 0 1 2 1.5V5.5Z"/>',
    'Notifications' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6 8a6 6 0 0 1 12 0c0 4 1.5 5.5 2 6H4c.5-.5 2-2 2-6Z"/><path stroke-linecap="round" d="M9.5 17a2.5 2.5 0 0 0 5 0"/>',
    'Security Settings' => '<rect x="5" y="10.5" width="14" height="9" rx="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>',
    'Backup & Restore' => '<ellipse cx="12" cy="6" rx="7" ry="2.5"/><path stroke-linecap="round" d="M5 6v12c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5V6"/><path stroke-linecap="round" d="M5 12c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5"/>',
    'System Logs' => '<path stroke-linecap="round" d="M8 6h12M8 12h12M8 18h12"/><path stroke-linecap="round" d="M4 6h.01M4 12h.01M4 18h.01"/>',
    'About System' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 11v5.5"/><path stroke-linecap="round" d="M12 7.75h.01"/>',
    'Finance Dashboard' => '<rect x="3.5" y="6" width="17" height="12.5" rx="1.5"/><path stroke-linecap="round" d="M3.5 10h17"/><circle cx="8" cy="14.25" r="1.25"/>',
    "My Children's Fees" => '<rect x="3.5" y="6" width="17" height="12.5" rx="1.5"/><path stroke-linecap="round" d="M3.5 10h17"/><circle cx="8" cy="14.25" r="1.25"/>',
    'Fee Categories' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 3.5H5a1 1 0 0 0-1 1V10l9.5 9.5a1 1 0 0 0 1.4 0l5.6-5.6a1 1 0 0 0 0-1.4L11 3.5Z"/><circle cx="7.75" cy="7.75" r="1.25"/>',
    'Fee Structures' => '<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/>',
    'Collect Payment' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7.5v9M9.5 9.5c0-1.1 1.1-2 2.5-2s2.5.7 2.5 1.75-1.1 1.75-2.5 1.75-2.5.7-2.5 1.75 1.1 1.75 2.5 1.75 2.5-.9 2.5-2"/>',
    'Payment History' => '<path stroke-linecap="round" d="M8 6h12M8 12h12M8 18h12"/><path stroke-linecap="round" d="M4 6h.01M4 12h.01M4 18h.01"/>',
    'Invoices' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5h7l3 3v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1Z"/><path stroke-linecap="round" d="M14 3.5V7h3.5M9 11.5h6M9 15h6"/>',
    'Expenses' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 11.5 12 4l8 7.5"/><path stroke-linecap="round" d="M6 10v9a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1v-9"/><path stroke-linecap="round" d="M12 13v4"/>',
    'Expense Categories' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 3.5H5a1 1 0 0 0-1 1V10l9.5 9.5a1 1 0 0 0 1.4 0l5.6-5.6a1 1 0 0 0 0-1.4L11 3.5Z"/><circle cx="7.75" cy="7.75" r="1.25"/>',
    'Requisitions' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 3.5h6a1 1 0 0 1 1 1V4h1a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h1v.5a1 1 0 0 0 1 1Z"/><path stroke-linecap="round" d="m9 12.5 2 2 4-4"/>',
    'Approval Queue' => '<rect x="4" y="4" width="16" height="16" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="m8.5 12.5 2.3 2.3L15.8 9.5"/>',
    'Financial Reports' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Discipline Dashboard' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" d="M12 8v4M12 15h.01"/>',
    'Discipline Cases' => '<rect x="5" y="3.5" width="14" height="17" rx="1.5"/><path stroke-linecap="round" d="M8.5 8h7M8.5 11.5h7M8.5 15h4"/>',
    'Discipline Categories' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 3.5H5a1 1 0 0 0-1 1V10l9.5 9.5a1 1 0 0 0 1.4 0l5.6-5.6a1 1 0 0 0 0-1.4L11 3.5Z"/><circle cx="7.75" cy="7.75" r="1.25"/>',
    'Warnings' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.29 3.86 1.82 18a1 1 0 0 0 .86 1.5h18.64a1 1 0 0 0 .86-1.5L13.71 3.86a1 1 0 0 0-1.72 0Z"/><path stroke-linecap="round" d="M12 9v4m0 4h.01"/>',
    'Suspensions' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M8.5 8.5l7 7M15.5 8.5l-7 7"/>',
    'Behavior Records' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m8.5 12 2.3 2.3L15.8 9.5"/>',
    'Behavior Categories' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 3.5H5a1 1 0 0 0-1 1V10l9.5 9.5a1 1 0 0 0 1.4 0l5.6-5.6a1 1 0 0 0 0-1.4L11 3.5Z"/><circle cx="7.75" cy="7.75" r="1.25"/>',
    "My Children's Discipline" => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" d="M12 8v4M12 15h.01"/>',
    'My Discipline Record' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" d="M12 8v4M12 15h.01"/>',
    'Discipline Reports' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Library Dashboard' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5v-13Z"/>',
    'Books' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5v-13Z"/>',
    'Book Categories' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 3.5H5a1 1 0 0 0-1 1V10l9.5 9.5a1 1 0 0 0 1.4 0l5.6-5.6a1 1 0 0 0 0-1.4L11 3.5Z"/><circle cx="7.75" cy="7.75" r="1.25"/>',
    'Authors' => '<circle cx="12" cy="8" r="3.25"/><path stroke-linecap="round" d="M5.5 20c0-3.6 2.9-6.5 6.5-6.5s6.5 2.9 6.5 6.5"/>',
    'Publishers' => '<rect x="4" y="4" width="16" height="16" rx="1.5"/><path stroke-linecap="round" d="M8 8.5h8M8 12h8M8 15.5h5"/>',
    'Borrow Book' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5v-13Z"/><path stroke-linecap="round" d="m15.5 10.5 2 2-2 2"/>',
    'Borrowing History' => '<path stroke-linecap="round" d="M8 6h12M8 12h12M8 18h12"/><path stroke-linecap="round" d="M4 6h.01M4 12h.01M4 18h.01"/>',
    'Return Book' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5v-13Z"/><path stroke-linecap="round" d="m12.5 10.5-2 2 2 2"/>',
    'Return History' => '<path stroke-linecap="round" d="M8 6h12M8 12h12M8 18h12"/><path stroke-linecap="round" d="M4 6h.01M4 12h.01M4 18h.01"/>',
    'Library Fines' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7.5v9M9.5 9.5c0-1.1 1.1-2 2.5-2s2.5.7 2.5 1.75-1.1 1.75-2.5 1.75-2.5.7-2.5 1.75 1.1 1.75 2.5 1.75 2.5-.9 2.5-2"/>',
    'Library Inventory' => '<rect x="4" y="7" width="16" height="13" rx="1.5"/><path stroke-linecap="round" d="M8 7V5.5A2 2 0 0 1 10 3.5h4a2 2 0 0 1 2 2V7"/>',
    'Library Reports' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Library Settings' => '<circle cx="12" cy="12" r="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.4 13a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V19a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 17.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
    "My Children's Library" => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5v-13Z"/>',
    'My Library' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5v-13Z"/>',
    'Communication Dashboard' => '<rect x="3.5" y="5" width="17" height="12" rx="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m7 20 3-3M17 20l-3-3"/>',
    'Announcements' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 10.5v3a1 1 0 0 0 1 1h1.5l4 3.5v-12l-4 3.5H5a1 1 0 0 0-1 1Z"/><path stroke-linecap="round" d="M15.5 9a4 4 0 0 1 0 6M18.5 6.5a8 8 0 0 1 0 11"/>',
    'Inbox' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16v12H4z"/><path stroke-linecap="round" stroke-linejoin="round" d="m4 7 8 6 8-6"/>',
    'Compose Message' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-6"/><path stroke-linecap="round" stroke-linejoin="round" d="M18.4 3.6a1.7 1.7 0 0 1 2.4 2.4L12 15l-4 1 1-4 9.4-8.4Z"/>',
    'Notification Center' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6 8a6 6 0 0 1 12 0c0 4 1.5 5.5 2 6H4c.5-.5 2-2 2-6Z"/><path stroke-linecap="round" d="M9.5 17a2.5 2.5 0 0 0 5 0"/>',
    'Chat' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5h16v10H8l-4 3.5v-3.5H4z"/>',
    'Communication Reports' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Communication Settings' => '<circle cx="12" cy="12" r="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.4 13a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V19a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 17.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
    'Dashboard Analytics' => '<rect x="3.5" y="12" width="4" height="8" rx="1"/><rect x="10" y="7" width="4" height="13" rx="1"/><rect x="16.5" y="4" width="4" height="16" rx="1"/>',
    'Student Reports' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5"/>',
    'Academic Reports' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 5.5a2 2 0 0 1 2-1.5H12v15H6.5a2 2 0 0 0-2 1.5V5.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 5.5a2 2 0 0 0-2-1.5H12v15h5.5a2 2 0 0 1 2 1.5V5.5Z"/>',
    'Attendance Reports' => '<rect x="6" y="4" width="12" height="16" rx="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 4V3a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v1"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 13 2 2 4-4"/>',
    'Finance Reports Hub' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Discipline Reports Hub' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Library Reports Hub' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Staff Reports' => '<circle cx="8.5" cy="7.5" r="3"/><circle cx="16" cy="9" r="2.25"/><path stroke-linecap="round" d="M2.75 19c0-3.2 2.6-5.5 5.75-5.5s5.75 2.3 5.75 5.5"/><path stroke-linecap="round" d="M15 14c2.3.2 4 2.1 4 5"/>',
    'Exam Reports Hub' => '<rect x="5" y="3.5" width="14" height="17" rx="1.5"/><path stroke-linecap="round" d="M8.5 8h7M8.5 11.5h7M8.5 15h4"/>',
    'Homework Reports' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5h7l3 3v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1Z"/><path stroke-linecap="round" d="M14 3.5V7h3.5"/>',
    'Communication Reports Hub' => '<path stroke-linecap="round" d="M5 20V10M11 20V4M17 20v-7"/>',
    'Custom Reports' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h7"/><circle cx="19" cy="17" r="2.5"/>',
];
$defaultIcon = '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5h7l3 3v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1Z"/><path stroke-linecap="round" d="M14 3.5V7h3.5"/>';
?>
<div id="sidebarBackdrop" class="fixed inset-0 z-30 bg-slate-900/40 hidden md:hidden"></div>

<style>
    #appSidebar.is-collapsed { width: 5rem; }
    #appSidebar.is-collapsed .sidebar-label,
    #appSidebar.is-collapsed .sidebar-group-label,
    #appSidebar.is-collapsed .sidebar-usercard-text { display: none; }
    #appSidebar.is-collapsed .sidebar-nav-item { justify-content: center; }
    #appSidebar.is-collapsed #sidebarCollapseToggle svg { transform: rotate(180deg); }
</style>

<aside id="appSidebar"
       class="fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 flex flex-col
              -translate-x-full transition-[transform,width] duration-200 ease-in-out
              md:sticky md:top-0 md:h-screen md:translate-x-0 md:flex md:z-20">
    <script>
        // Applied synchronously (before the rest of the sidebar paints) so a
        // previously-collapsed sidebar doesn't flash full-width on page load.
        (function () {
            try {
                if (localStorage.getItem('sidebarCollapsed') === '1') {
                    document.getElementById('appSidebar').classList.add('is-collapsed');
                }
            } catch (e) {}
        })();
    </script>
    <div class="h-16 flex items-center gap-2.5 px-5 border-b border-slate-100 flex-shrink-0">
        <?php if (!empty($schoolLogoPath)): ?>
            <img src="<?= h($schoolLogoPath) ?>" alt="<?= h($schoolName) ?>" class="h-9 w-9 rounded-lg object-contain flex-shrink-0">
        <?php else: ?>
            <div class="h-9 w-9 rounded-lg bg-blue-800 flex items-center justify-center flex-shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="1.8" class="h-5 w-5">
                    <path d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
        <?php endif; ?>
        <span class="sidebar-label font-bold text-slate-800 text-sm leading-tight truncate"><?= h($schoolName ?? APP_NAME) ?></span>
        <button id="sidebarCollapseToggle" type="button" aria-label="Collapse sidebar"
                class="hidden md:flex ml-auto h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4 transition-transform duration-200">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.5 5 8 12l6.5 7"/>
            </svg>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto overflow-x-hidden px-3 py-4 space-y-5">
        <?php foreach ($menuItems as $group): ?>
            <div>
                <?php if (!empty($group['label'])): ?>
                    <div class="sidebar-group-label px-3 mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400"><?= h($group['label']) ?></div>
                <?php endif; ?>
                <div class="space-y-0.5">
                    <?php foreach ($group['items'] as $item):
                        $isActive = $currentPath !== '' && $currentPath === $item['path'];
                        $icon = $sidebarIcons[$item['label']] ?? $defaultIcon;
                    ?>
                        <a href="<?= h($item['path']) ?>" title="<?= h($item['label']) ?>"
                           class="sidebar-nav-item group relative flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition
                                  <?= $isActive ? '' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?>"
                           <?= $isActive ? 'style="background-color: var(--brand-accent-bg); color: var(--brand-accent-text);"' : '' ?>>
                            <?php if ($isActive): ?>
                                <span class="absolute left-0 top-1.5 bottom-1.5 w-0.5 rounded-full" style="background-color: var(--brand-accent-text);"></span>
                            <?php endif; ?>
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5 flex-shrink-0"><?= $icon ?></svg>
                            <span class="sidebar-label truncate flex-1"><?= h($item['label']) ?></span>
                            <?php if (!empty($item['badge'])): ?>
                                <span class="sidebar-label bg-red-600 text-white text-[10px] font-semibold rounded-full min-w-[1.1rem] h-[1.1rem] flex items-center justify-center px-1"><?= (int) $item['badge'] > 99 ? '99+' : (int) $item['badge'] ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="border-t border-slate-100 p-3 flex-shrink-0 space-y-1">
        <?php if ($sidebarCanViewSettings):
            $isSettingsActive = $currentPath !== '' && str_starts_with($currentPath, '/School/modules/settings/')
                || str_starts_with((string) $currentPath, '/School/modules/security/')
                || str_starts_with((string) $currentPath, '/School/modules/backups/')
                || str_starts_with((string) $currentPath, '/School/modules/audit_logs/');
        ?>
            <a href="/School/modules/settings/index.php" title="Settings"
               class="sidebar-nav-item group relative flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition
                      <?= $isSettingsActive ? '' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?>"
               <?= $isSettingsActive ? 'style="background-color: var(--brand-accent-bg); color: var(--brand-accent-text);"' : '' ?>>
                <?php if ($isSettingsActive): ?>
                    <span class="absolute left-0 top-1.5 bottom-1.5 w-0.5 rounded-full" style="background-color: var(--brand-accent-text);"></span>
                <?php endif; ?>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5 flex-shrink-0">
                    <path stroke-linecap="round" d="M4 7h6M14 7h6M4 12h10M18 12h2M4 17h6M14 17h6"/><circle cx="12" cy="7" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="12" cy="17" r="2"/>
                </svg>
                <span class="sidebar-label truncate">Settings</span>
            </a>
        <?php endif; ?>
        <?php if ($sidebarUser !== null): ?>
            <?php
                $sidebarInitial = strtoupper(substr((string) $sidebarUser['full_name'], 0, 1)) ?: '?';
                $sidebarProfileHref = $sidebarCanViewProfile ? '/School/modules/profile/index.php' : '#';
            ?>
            <a href="<?= h($sidebarProfileHref) ?>" title="Profile: <?= h((string) $sidebarUser['full_name']) ?>"
               class="sidebar-nav-item flex items-center gap-3 px-2 py-2 rounded-lg hover:bg-slate-50 transition <?= $sidebarCanViewProfile ? '' : 'pointer-events-none' ?>">
                <span class="h-9 w-9 rounded-full bg-slate-200 flex items-center justify-center text-slate-600 text-sm font-semibold flex-shrink-0"><?= h($sidebarInitial) ?></span>
                <span class="sidebar-usercard-text min-w-0">
                    <span class="block text-sm font-medium text-slate-800 truncate"><?= h((string) $sidebarUser['full_name']) ?></span>
                    <span class="block text-xs text-slate-400 truncate"><?= h((string) ($sidebarRoleName ?? '')) ?></span>
                </span>
            </a>
        <?php endif; ?>
        <a href="/School/logout.php" title="Logout"
           class="sidebar-nav-item flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium text-red-600 hover:bg-red-50 transition">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 4H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h3"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 16l4-4-4-4"/>
                <path stroke-linecap="round" d="M20 12H9"/>
            </svg>
            <span class="sidebar-label">Logout</span>
        </a>
        <p class="sidebar-label text-center text-[11px] text-slate-300 pt-1">v<?= h(APP_VERSION) ?></p>
    </div>
</aside>
