<?php
require 'vendor/autoload.php'; // Composer autoload for SendGrid

// CONFIGURE THIS FIRST
require 'secrets.php'; // Load the key from the hidden file
$apiKey = $sendgrid_api_key; // Use the variable you defined in secrets.php
$SENDER_EMAIL = 'nkaagyeman@gmail.com';      
$SENDER_NAME = 'StudyFlow Reminders';

// --- DB Connection ---
$conn = new mysqli('127.0.0.1', 'root', '', 'studyflow');
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Set timezone
date_default_timezone_set('Africa/Accra');

// Define reminder time window (now to 1 hour ahead)
$now = date('Y-m-d H:i:s');
$next_hour = date('Y-m-d H:i:s', strtotime('+1 hour'));

// Fetch assignments due within 1 hour
$sql = "
    SELECT a.title, a.deadline, u.email, u.username
    FROM assignments a
    JOIN users u ON a.user_id = u.user_id
    WHERE a.deadline BETWEEN ? AND ? AND a.reminder_sent = 0

";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $now, $next_hour);
$stmt->execute();
$result = $stmt->get_result();

$assignments = [];
while ($row = $result->fetch_assoc()) {
    $assignments[] = $row;
}
$stmt->close();
$conn->close();

// Send Email Reminders 
// Initialize SendGrid client with API key for email service
$sendgrid = new \SendGrid($SENDGRID_API_KEY);

// Loop through each assignment task that needs a reminder
foreach ($assignments as $task) {
   // Create a new email object for SendGrid
   $email = new \SendGrid\Mail\Mail();
   // Set sender email address and name
   $email->setFrom($SENDER_EMAIL, $SENDER_NAME);
   // Set email subject with assignment title
   $email->setSubject("⏰ Upcoming Assignment: " . $task['title']);
   // Add recipient email and username
   $email->addTo($task['email'], $task['username']);

   // Format the deadline for better readability
   $formatted_deadline = date("g:i A, M j", strtotime($task['deadline']));
   // Create HTML content for the email body
   $htmlContent = "
       Hello " . htmlspecialchars($task['username']) . ",<br><br>
       This is a friendly reminder from <strong>StudyFlow</strong>.<br>
       Your assignment <strong>" . htmlspecialchars($task['title']) . "</strong> is due at <strong>
       $formatted_deadline</strong>.<br><br>
       Please make sure to complete and submit it on time.<br><br>
       – StudyFlow Team
   ";

   // Add the HTML content to the email
   $email->addContent("text/html", $htmlContent);
 
   // Try to send the email
   try {
       // Send the email through SendGrid API
       $response = $sendgrid->send($email);
       // Get the HTTP status code from the response
       $status = $response->statusCode();
       // Output confirmation message with status
       echo "Email sent to: " . $task['email'] . " (Status: $status)\n";
       
       // Check if email was successfully sent (status code < 400 indicates success)
       if ($status < 400) {
           // Connect to database to mark reminder as sent
           $conn = new mysqli('127.0.0.1', 'root', '', 'studyflow');
           // Check if database connection was successful
           if (!$conn->connect_error) {
               // Prepare SQL statement to update reminder_sent flag
               $update = $conn->prepare("UPDATE assignments SET reminder_sent = 1 WHERE title = ? AND deadline = ?");
               // Bind parameters: task title and deadline to identify the specific assignment
               $update->bind_param("ss", $task['title'], $task['deadline']);
               $update->execute();
               $update->close();
               $conn->close();
           }
       }
   } catch (Exception $e) {
       // Handle any exceptions that occur during email sending
       echo 'Caught exception: ',  $e->getMessage(), "\n";
   }
}