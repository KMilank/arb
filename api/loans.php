<?php
require_once 'config.php';

$conn = getDBConnection();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Get loans (for staff or customer)
    $customerId = $_GET['customerId'] ?? '';
    $status = $_GET['status'] ?? '';
    
    $query = "SELECT l.*, c.first_name, c.last_name, c.account_number 
              FROM loan_requests l
              JOIN customers c ON l.customer_id = c.customer_id
              WHERE 1=1";
    
    $params = [];
    $types = '';
    
    if (!empty($customerId)) {
        $query .= " AND l.customer_id = ?";
        $params[] = $customerId;
        $types .= 's';
    }
    
    if (!empty($status)) {
        $query .= " AND l.status = ?";
        $params[] = $status;
        $types .= 's';
    }
    
    $query .= " ORDER BY l.requested_at DESC";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $loans = [];
    while ($row = $result->fetch_assoc()) {
        $loans[] = $row;
    }
    
    sendResponse(true, 'Loans retrieved', $loans);
    
} elseif ($method === 'POST') {
    // Request a new loan
    $input = json_decode(file_get_contents('php://input'), true);
    
    $customerId = $conn->real_escape_string($input['customerId']);
    $loanType = $conn->real_escape_string($input['loanType']);
    $amount = floatval($input['amount']);
    $purpose = $conn->real_escape_string($input['purpose'] ?? '');
    
    $loanId = 'L' . time();
    
    $query = "INSERT INTO loan_requests (loan_id, customer_id, loan_type, amount, purpose, status, requested_at)
              VALUES (?, ?, ?, ?, ?, 'Pending', NOW())";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('sssds', $loanId, $customerId, $loanType, $amount, $purpose);
    
    if ($stmt->execute()) {
        sendResponse(true, 'Loan request submitted successfully', ['loanId' => $loanId]);
    } else {
        sendResponse(false, 'Failed to submit loan request');
    }
    
} elseif ($method === 'PUT') {
    // Approve/Reject loan
    $input = json_decode(file_get_contents('php://input'), true);
    
    $loanId = $conn->real_escape_string($input['loanId']);
    $action = $conn->real_escape_string($input['action']); // 'approve' or 'reject'
    $staffId = $conn->real_escape_string($input['staffId']);
    $reason = $conn->real_escape_string($input['reason'] ?? '');
    
    if ($action === 'approve') {
        $success = 0;
        $message = '';
        
        $stmt = $conn->prepare("CALL sp_approve_loan(?, ?, ?, @success, @msg)");
        $stmt->bind_param('sss', $loanId, $staffId, $reason);
        $stmt->execute();
        
        $result = $conn->query("SELECT @success AS success, @msg AS message");
        $output = $result->fetch_assoc();
        
        sendResponse($output['success'] == 1, $output['message']);
        
    } elseif ($action === 'reject') {
        $query = "UPDATE loan_requests 
                  SET status = 'Rejected', rejected_at = NOW(), rejected_by = ?, rejection_reason = ?
                  WHERE loan_id = ?";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param('sss', $staffId, $reason, $loanId);
        
        if ($stmt->execute()) {
            // Create notification
            $notifQuery = "INSERT INTO notifications (notification_id, customer_id, title, message, notification_type, related_id, created_at)
                          SELECT CONCAT('NOTIF_', UNIX_TIMESTAMP()), customer_id, 'Loan Rejected', 
                                 CONCAT('Your loan application has been rejected. Reason: ', ?), 
                                 'rejected', ?, NOW()
                          FROM loan_requests WHERE loan_id = ?";
            $stmt = $conn->prepare($notifQuery);
            $stmt->bind_param('sss', $reason, $loanId, $loanId);
            $stmt->execute();
            
            sendResponse(true, 'Loan rejected');
        } else {
            sendResponse(false, 'Failed to reject loan');
        }
    }
}

$conn->close();
?>