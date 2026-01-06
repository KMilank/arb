<?php
require_once 'config.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

$conn = getDBConnection();

// Get JSON input
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

// Log for debugging
error_log("Registration attempt: " . print_r($input, true));

// Validate input
if (!$input) {
    sendResponse(false, 'Invalid input data');
}

$firstName = $conn->real_escape_string($input['firstName'] ?? '');
$lastName = $conn->real_escape_string($input['lastName'] ?? '');
$email = $conn->real_escape_string($input['email'] ?? '');
$phone = $conn->real_escape_string($input['phone'] ?? '');
$password = $input['password'] ?? '';

// Validate fields
if (empty($firstName) || empty($lastName) || empty($email) || empty($phone) || empty($password)) {
    sendResponse(false, 'All fields are required');
}

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(false, 'Invalid email format');
}

// Check if email or phone already exists
$checkQuery = "SELECT customer_id FROM customers WHERE email = ? OR phone = ?";
$stmt = $conn->prepare($checkQuery);
$stmt->bind_param('ss', $email, $phone);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    sendResponse(false, 'Email or phone number already registered');
}

// Generate customer ID and account number
$customerId = 'C' . time();
$accountNumber = 'AC' . rand(100000, 999999);
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

// Insert customer
$insertQuery = "INSERT INTO customers (customer_id, first_name, last_name, email, phone, password_hash, account_number, account_type, initial_balance, is_active, registered_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Savings', 45000500.00, 1, NOW())";

$stmt = $conn->prepare($insertQuery);
$stmt->bind_param('ssssss', $customerId, $firstName, $lastName, $email, $phone, $passwordHash, $accountNumber);

if ($stmt->execute()) {
    sendResponse(true, 'Account created successfully', [
        'customerId' => $customerId,
        'accountNumber' => $accountNumber,
        'firstName' => $firstName,
        'lastName' => $lastName,
        'email' => $email,
        'balance' => 45000500.00
    ]);
} else {
    error_log("Database error: " . $conn->error);
    sendResponse(false, 'Registration failed: Database error');
}

$conn->close();
?>