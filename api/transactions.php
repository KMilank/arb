<?php
require_once 'config.php';

$conn = getDBConnection();

// Handle different request methods
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Get transactions for a customer
    $customerId = $_GET['customerId'] ?? '';
    
    if (empty($customerId)) {
        sendResponse(false, 'Customer ID required');
    }
    
    $query = "SELECT transaction_id, transaction_type, amount, narration, reference, 
                     operator, to_account, to_phone, status, transaction_date
              FROM transactions 
              WHERE customer_id = ? 
              ORDER BY transaction_date DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('s', $customerId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    
    sendResponse(true, 'Transactions retrieved', $transactions);
    
} elseif ($method === 'POST') {
    // Process a new transaction
    $input = json_decode(file_get_contents('php://input'), true);
    
    $customerId = $conn->real_escape_string($input['customerId']);
    $transactionType = $conn->real_escape_string($input['transactionType']);
    $amount = floatval($input['amount']);
    $narration = $conn->real_escape_string($input['narration'] ?? '');
    $toAccount = $conn->real_escape_string($input['toAccount'] ?? '');
    $operator = $conn->real_escape_string($input['operator'] ?? '');
    
    // Call stored procedure to process transaction
    $transactionId = '';
    $success = 0;
    $message = '';
    
    $stmt = $conn->prepare("CALL sp_process_transaction(?, ?, ?, ?, @tid, @success, @msg)");
    $stmt->bind_param('ssds', $customerId, $transactionType, $amount, $narration);
    $stmt->execute();
    
    // Get output parameters
    $result = $conn->query("SELECT @tid AS transaction_id, @success AS success, @msg AS message");
    $output = $result->fetch_assoc();
    
    if ($output['success'] == 1) {
        // Update transaction with additional details
        if (!empty($toAccount) || !empty($operator)) {
            $updateQuery = "UPDATE transactions SET to_account = ?, operator = ? WHERE transaction_id = ?";
            $stmt = $conn->prepare($updateQuery);
            $stmt->bind_param('sss', $toAccount, $operator, $output['transaction_id']);
            $stmt->execute();
        }
        
        sendResponse(true, $output['message'], ['transactionId' => $output['transaction_id']]);
    } else {
        sendResponse(false, $output['message']);
    }
}

$conn->close();
?>