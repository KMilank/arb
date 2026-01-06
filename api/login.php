<?php
require_once 'config.php';

$conn = getDBConnection();

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

$identifier = $conn->real_escape_string($input['identifier']); // email, phone, or account number
$password = $input['password'];

// Validate inputs
if (empty($identifier) || empty($password)) {
    sendResponse(false, 'Please enter your credentials');
}

// Find customer by email, phone, or account number
$query = "SELECT customer_id, first_name, last_name, email, phone, password_hash, account_number, is_active, initial_balance 
          FROM customers 
          WHERE email = ? OR phone = ? OR account_number = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param('sss', $identifier, $identifier, $identifier);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    sendResponse(false, 'Account not found. Please register.');
}

$customer = $result->fetch_assoc();

// Check if account is active
if ($customer['is_active'] != 1) {
    sendResponse(false, 'Your account is currently inactive. Please contact the bank.');
}

// Verify password
if (!password_verify($password, $customer['password_hash'])) {
    sendResponse(false, 'Invalid password');
}

// Update last login
$updateQuery = "UPDATE customers SET last_login = NOW() WHERE customer_id = ?";
$stmt = $conn->prepare($updateQuery);
$stmt->bind_param('s', $customer['customer_id']);
$stmt->execute();

// Calculate current balance
$balanceQuery = "SELECT 
                    c.initial_balance + COALESCE(SUM(CASE 
                        WHEN t.transaction_type IN ('debit', 'transfer', 'bill', 'momo') THEN -t.amount
                        WHEN t.transaction_type = 'loan_disbursement' THEN t.amount
                        ELSE 0 
                    END), 0) AS current_balance
                 FROM customers c
                 LEFT JOIN transactions t ON c.customer_id = t.customer_id
                 WHERE c.customer_id = ?
                 GROUP BY c.customer_id, c.initial_balance";

$stmt = $conn->prepare($balanceQuery);
$stmt->bind_param('s', $customer['customer_id']);
$stmt->execute();
$balanceResult = $stmt->get_result();
$balanceData = $balanceResult->fetch_assoc();

sendResponse(true, 'Login successful', [
    'customerId' => $customer['customer_id'],
    'firstName' => $customer['first_name'],
    'lastName' => $customer['last_name'],
    'email' => $customer['email'],
    'phone' => $customer['phone'],
    'accountNumber' => $customer['account_number'],
    'balance' => $balanceData['current_balance']
]);

$conn->close();
?>