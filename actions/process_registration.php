<?php
// actions/process_registration.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined('ROOT_DIR')) {
    require_once __DIR__ . '/../roots.php'; 
}
// Ensure PDO is available
if (!isset($pdo)) {
    require_once __DIR__ . '/../includes/config.php';
}
require_once __DIR__ . '/../includes/registration_validator.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/member_identity.php'; // username + auto-email helpers
require_once __DIR__ . '/../includes/request_input.php';   // fields as plain text (bots post lists)

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- Security gate: message language, CSRF token, bot honeypot ---
    // Every single-value field as text; only the children's rows are lists. A
    // bot posting password[]=x then gets the normal "please fill in" answer
    // instead of a crash (Sentry, 2026-12-21). Real forms only send text.
    $_POST = vk_input_scalars($_POST, ['child_name', 'child_dob', 'child_age', 'child_gender']);
    $req_lang = vk_input_lang($_POST['preferred_language'] ?? null);

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $response['message'] = ($req_lang === 'sw')
            ? 'Kipindi chako kimeisha au ombi si salama. Tafadhali onyesha upya ukurasa kisha ujaribu tena.'
            : 'Your session has expired or the request was not secure. Please refresh the page and try again.';
        echo json_encode($response);
        exit;
    }

    // Honeypot: a hidden field real users never see/fill; automated bots do.
    // Field name must match the neutral one rendered in register.php (hp_token).
    if (trim($_POST['hp_token'] ?? '') !== '') {
        $response['message'] = ($req_lang === 'sw')
            ? 'Usajili haukuweza kukamilika.'
            : 'Your registration could not be processed.';
        echo json_encode($response);
        exit;
    }

    // Phase 1 Fields
    $first_name = trim($_POST['first_name'] ?? '');
    $middle_name = trim($_POST['middle_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = $_POST['phone'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $dob = $_POST['dob'] ?? null;
    $nida_number = $_POST['nida_number'] ?? '';
    
    $religion = $_POST['religion'] ?? '';
    if ($religion === 'Nyingine' && !empty($_POST['religion_other'])) {
        $religion = $_POST['religion_other'];
    }
    $birth_region   = $_POST['birth_region'] ?? '';
    $marital_status_in = $_POST['marital_status'] ?? 'Single';
    $marital_status = in_array($marital_status_in, ['Single', 'Married'], true) ? $marital_status_in : 'Single';

    $password = $_POST['password'] ?? '';
    
    // Phase 2 Fields (Residence)
    $country = $_POST['country'] ?? 'Tanzania';
    $state = $_POST['state'] ?? '';
    $district = $_POST['district'] ?? '';
    $ward = $_POST['ward'] ?? '';
    $street = $_POST['street'] ?? '';
    $house_number = $_POST['house_number'] ?? '';
    
    // Phase 2 Fields (Next of Kin)
    $nok_name = $_POST['next_of_kin_name'] ?? '';
    $nok_relationship = $_POST['next_of_kin_relationship'] ?? '';
    $nok_phone = $_POST['next_of_kin_phone'] ?? '';
    $nok_age = $_POST['nok_age'] ?? null;
    $nok_country = $_POST['nok_country'] ?? 'Tanzania';
    $nok_state = $_POST['nok_state'] ?? '';
    $nok_district = $_POST['nok_district'] ?? '';
    $nok_ward = $_POST['nok_ward'] ?? '';
    $nok_street = $_POST['nok_street'] ?? '';
    $nok_house_number = $_POST['nok_house_number'] ?? '';

    // NEW: Phase 2 Family Fields
    $spouse_first_name = trim($_POST['spouse_first_name'] ?? '');
    $spouse_middle_name = trim($_POST['spouse_middle_name'] ?? '');
    $spouse_last_name = trim($_POST['spouse_last_name'] ?? '');
    $spouse_email = trim($_POST['spouse_email'] ?? '');
    $spouse_phone = $_POST['spouse_phone'] ?? '';
    $spouse_gender = $_POST['spouse_gender'] ?? '';
    $spouse_dob = $_POST['spouse_dob'] ?? null;
    $spouse_nida = $_POST['spouse_nida'] ?? '';
    $spouse_religion = $_POST['spouse_religion'] ?? '';
    $spouse_birth_region = $_POST['spouse_birth_region'] ?? '';

    // Handle Children as JSON
    $children = [];
    $child_names = $_POST['child_name'] ?? [];
    $child_ages = $_POST['child_age'] ?? [];
    $child_genders = $_POST['child_gender'] ?? [];
    $child_dobs = $_POST['child_dob'] ?? [];
    $child_files = $_FILES['child_photo'] ?? null; // PR-D: optional per-child photo

    for ($i = 0; $i < count($child_names); $i++) {
        if (!empty($child_names[$i])) {
            $dob = $child_dobs[$i] ?? '';
            // Age is derived from DOB server-side; fall back to any posted age.
            $age = $dob !== '' ? vk_age_from_dob($dob) : ($child_ages[$i] ?? '');
            $children[] = [
                'name' => $child_names[$i],
                'dob' => $dob,
                'age' => $age,
                'gender' => $child_genders[$i] ?? '',
                'photo' => vk_save_child_photo($child_files, $i, vk_storage_path('uploads/avatars') . '/'),
            ];
        }
    }
    $children_data = json_encode($children);

    // Parent Fields (PR-B: structured name + six-field location + optional photo)
    $father_first_name   = $_POST['father_first_name'] ?? '';
    $father_middle_name  = $_POST['father_middle_name'] ?? '';
    $father_last_name    = $_POST['father_last_name'] ?? '';
    $father_phone        = $_POST['father_phone'] ?? '';
    $father_country      = $_POST['father_country'] ?? '';
    $father_state        = $_POST['father_state'] ?? '';
    $father_district     = $_POST['father_district'] ?? '';
    $father_ward         = $_POST['father_ward'] ?? '';
    $father_street       = $_POST['father_street'] ?? '';
    $father_house_number = $_POST['father_house_number'] ?? '';
    $mother_first_name   = $_POST['mother_first_name'] ?? '';
    $mother_middle_name  = $_POST['mother_middle_name'] ?? '';
    $mother_last_name    = $_POST['mother_last_name'] ?? '';
    $mother_phone        = $_POST['mother_phone'] ?? '';
    $mother_country      = $_POST['mother_country'] ?? '';
    $mother_state        = $_POST['mother_state'] ?? '';
    $mother_district     = $_POST['mother_district'] ?? '';
    $mother_ward         = $_POST['mother_ward'] ?? '';
    $mother_street       = $_POST['mother_street'] ?? '';
    $mother_house_number = $_POST['mother_house_number'] ?? '';
    // Keep the legacy single-column fields populated for existing reports/views.
    $father_name = vk_full_name($father_first_name, $father_middle_name, $father_last_name);
    $mother_name = vk_full_name($mother_first_name, $mother_middle_name, $mother_last_name);
    $father_location = $father_state;
    $father_sub_location = $father_ward;
    $mother_location = $mother_state;
    $mother_sub_location = $mother_ward;

    // Guarantor Fields
    $guarantor_name = $_POST['guarantor_name'] ?? '';
    $guarantor_phone = $_POST['guarantor_phone'] ?? '';
    $guarantor_rel = $_POST['guarantor_rel'] ?? '';
    // PR-C: six-field location. The public form has no member picker, so the
    // guarantor is never linked to an existing member here.
    $guarantor_member_id    = null;
    $guarantor_country      = $_POST['guarantor_country'] ?? '';
    $guarantor_state        = $_POST['guarantor_state'] ?? '';
    $guarantor_district     = $_POST['guarantor_district'] ?? '';
    $guarantor_ward         = $_POST['guarantor_ward'] ?? '';
    $guarantor_street       = $_POST['guarantor_street'] ?? '';
    $guarantor_house_number = $_POST['guarantor_house_number'] ?? '';
    $guarantor_location = $guarantor_state; // keep legacy column populated

    // Phase 3 Fields (Finance)
    $entrance_fee = $_POST['entrance_fee'] ?? 0;
    
    // Defaults
    $user_role = 'Member';
    $status = 'pending';
    // Was: a missing field passed the check as 'en' but then returned the missing
    // value itself (null), and validate_registration_input() threw a TypeError.
    $preferred_language = vk_input_lang($_POST['preferred_language'] ?? null);

    // Username base: first initial + last name (made unique against the DB below).
    $base_username = vk_build_username($first_name, $last_name);

    // Server-side format & required-field validation (authoritative gate).
    // Mirrors the client-side rules in register.php and reports the SPECIFIC
    // problem(s) instead of failing with a vague message or inserting bad data.
    // requireEmail=false: a member who gives no email gets an auto-generated
    // identity email (username@domain) below; a typed email is still kept.
    $validation_errors = validate_registration_input($_POST, $_FILES, $preferred_language, true, true, true, false);
    if (!empty($validation_errors)) {
        $response['message'] = implode("\n", $validation_errors);
        echo json_encode($response);
        exit;
    }

    // Canonicalise email & phone AFTER validation so duplicate detection and
    // storage stay consistent (0712… and +255712… are the same person).
    $email = strtolower($email);
    $phone = reg_normalize_phone($phone);

    $full_name = trim("$first_name $middle_name $last_name");

    try {
        // Resolve a unique username first, so a fallback email can be built from it.
        $username = vk_unique_username($pdo, $base_username);

        // Self-registration: keep the member's real email if they gave one;
        // otherwise auto-generate an identity email username@<site-domain>.
        if ($email === '') {
            $email = vk_build_member_email($username, vk_member_email_domain($pdo));
        }

        // Check if email already exists
        $stmtEmail = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmtEmail->execute([$email]);

        // Check if phone already exists
        $stmtPhone = $pdo->prepare("SELECT user_id FROM users WHERE phone = ?");
        $stmtPhone->execute([$phone]);

        if ($stmtEmail->rowCount() > 0) {
            $response['message'] = ($preferred_language === 'sw') ? 'Barua pepe hii tayari imesajiliwa.' : 'This email address is already registered.';
        } elseif ($stmtPhone->rowCount() > 0) {
            $response['message'] = ($preferred_language === 'sw') ? 'Namba hii ya simu tayari imesajiliwa.' : 'A user with this phone number already exists.';
        } else {
            // Get Member role_id
            $role_stmt = $pdo->prepare("SELECT role_id FROM roles WHERE LOWER(role_name) LIKE '%member%' OR LOWER(role_name) LIKE '%mwanachama%' LIMIT 1");
            $role_stmt->execute();
            $member_role_id = $role_stmt->fetchColumn() ?: null;

            $pdo->beginTransaction();

            // 1. Handle Passport Photo Upload
            $avatar = null;
            if (isset($_FILES['passport_photo']) && $_FILES['passport_photo']['error'] === 0) {
                $upload_dir = vk_storage_path('uploads/avatars') . '/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                
                $file_ext = pathinfo($_FILES['passport_photo']['name'], PATHINFO_EXTENSION);
                $file_name = 'user_' . time() . '_' . uniqid() . '.' . $file_ext;
                if (move_uploaded_file($_FILES['passport_photo']['tmp_name'], $upload_dir . $file_name)) {
                    $avatar = $file_name;
                }
            }

            // 1b. Optional parent passport photos (PR-B). Same store as the member avatar.
            $vk_save_photo = function ($field) {
                if (isset($_FILES[$field]) && $_FILES[$field]['error'] === 0) {
                    $dir = vk_storage_path('uploads/avatars') . '/';
                    if (!is_dir($dir)) mkdir($dir, 0777, true);
                    $ext = pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION);
                    $name = $field . '_' . time() . '_' . uniqid() . '.' . $ext;
                    if (move_uploaded_file($_FILES[$field]['tmp_name'], $dir . $name)) return $name;
                }
                return null;
            };
            $father_photo = $vk_save_photo('father_photo');
            $mother_photo = $vk_save_photo('mother_photo');
            $spouse_photo = $vk_save_photo('spouse_photo');

            // 2. Insert into users table
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("
                INSERT INTO users (username, email, password, first_name, middle_name, last_name, phone, user_role, role_id, status, avatar, preferred_language, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$username, $email, $hashed_password, $first_name, $middle_name, $last_name, $phone, $user_role, $member_role_id, $status, $avatar, $preferred_language]);
            $user_id = $pdo->lastInsertId();

            // 3. Insert into customers table
            $stmt = $pdo->prepare("
                INSERT INTO customers (
                    first_name, middle_name, last_name, customer_name, email, phone, gender, religion, birth_region, dob, nida_number,
                    country, state, district, ward, street, house_number,
                    marital_status,
                    spouse_first_name, spouse_middle_name, spouse_last_name, spouse_email, spouse_phone, spouse_gender, spouse_dob, spouse_nida,
                    spouse_religion, spouse_birth_region, spouse_photo,
                    children_data,
                    father_name, father_first_name, father_middle_name, father_last_name, father_phone,
                    father_location, father_sub_location,
                    father_country, father_state, father_district, father_ward, father_street, father_house_number, father_photo,
                    mother_name, mother_first_name, mother_middle_name, mother_last_name, mother_phone,
                    mother_location, mother_sub_location,
                    mother_country, mother_state, mother_district, mother_ward, mother_street, mother_house_number, mother_photo,
                    guarantor_member_id, guarantor_name, guarantor_phone, guarantor_rel, guarantor_location,
                    guarantor_country, guarantor_state, guarantor_district, guarantor_ward, guarantor_street, guarantor_house_number,
                    status, initial_savings, user_id, created_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?,
                    ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?,
                    ?,
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, NOW()
                )
            ");
            $stmt->execute([
                $first_name, $middle_name, $last_name, $full_name, $email, $phone, $gender, $religion, $birth_region, $dob, $nida_number,
                $country, $state, $district, $ward, $street, $house_number,
                $marital_status,
                $spouse_first_name, $spouse_middle_name, $spouse_last_name, $spouse_email, $spouse_phone, $spouse_gender, $spouse_dob, $spouse_nida,
                $spouse_religion, $spouse_birth_region, $spouse_photo,
                $children_data,
                $father_name, $father_first_name, $father_middle_name, $father_last_name, $father_phone,
                $father_location, $father_sub_location,
                $father_country, $father_state, $father_district, $father_ward, $father_street, $father_house_number, $father_photo,
                $mother_name, $mother_first_name, $mother_middle_name, $mother_last_name, $mother_phone,
                $mother_location, $mother_sub_location,
                $mother_country, $mother_state, $mother_district, $mother_ward, $mother_street, $mother_house_number, $mother_photo,
                $guarantor_member_id, $guarantor_name, $guarantor_phone, $guarantor_rel, $guarantor_location,
                $guarantor_country, $guarantor_state, $guarantor_district, $guarantor_ward, $guarantor_street, $guarantor_house_number,
                $status, $entrance_fee, $user_id
            ]);
            $customer_id = $pdo->lastInsertId();

            // 4. Handle Entrance Fee Slip (Kianzio)
            $evidence_path = null;
            if (isset($_FILES['kianzio_slip']) && $_FILES['kianzio_slip']['error'] === 0) {
                $contrib_dir = vk_storage_path('uploads/contributions') . '/';
                if (!is_dir($contrib_dir)) mkdir($contrib_dir, 0777, true);
                
                $file_ext = pathinfo($_FILES['kianzio_slip']['name'], PATHINFO_EXTENSION);
                $file_name = 'kianzio_' . time() . '_' . uniqid() . '.' . $file_ext;
                if (move_uploaded_file($_FILES['kianzio_slip']['tmp_name'], $contrib_dir . $file_name)) {
                    $evidence_path = 'uploads/contributions/' . $file_name;
                }
            }

            // Create contribution record if fee is paid
            if ($entrance_fee > 0) {
                $stmt = $pdo->prepare("
                    INSERT INTO contributions (member_id, amount, contribution_date, description, status, evidence_path, created_at)
                    VALUES (?, ?, CURRENT_DATE, 'Group registration entrance fee', 'pending', ?, CURRENT_TIMESTAMP)
                ");
                $stmt->execute([$customer_id, $entrance_fee, $evidence_path]);
            }
            
            $pdo->commit();
            $response['success'] = true;
            $response['message'] = 'Registration received! Please wait for the Admin to approve your account before you can start using the system.';
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $response['message'] = 'Database error: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>
