<?php
require 'lib.php';

// This allows the submit server to retrieve all of the
// metadata about a single paper, including title, abstract,
// author information, etc. It does not support pulling
// any PDFs.
global $Opt;

header('Content-Type: application/json');
if ($Opt['iacrType'] !== $_GET['venue'] ||
    strval($Opt['year']) !== $_GET['year'] ||
    !IACR_Hmac::is_authenticated($_GET)) {
  showError('wrong year:' . $Opt['year']);
  exit;
}
  
try {
  $dbname = $Opt['dbName'];
  $db = new PDO("mysql:host=localhost;dbname=$dbname;charset=utf8", $Opt['dbUser'], $Opt['dbPassword']);
  $sql = 'SELECT title,authorInformation,abstract FROM Paper WHERE outcome > 0 AND timeWithdrawn = 0 and paperId=:paperId';
  $stmt = $db->prepare($sql);
  $stmt->bindParam(':paperId', $_GET['paperId']);
  if (!$stmt->execute()) {
    showError('Unable to execute');
    $db = null;
    exit;
  }

  $paper = $stmt->fetch(PDO::FETCH_ASSOC);
  $authorInfo = preg_split("/[\n]/", $paper["authorInformation"], -1, PREG_SPLIT_NO_EMPTY);
  $paper["authors"] = array();
  $paper["affiliations"] = array();
  $paper["authorlist"] = array();
  $authorObjects = array();
  // concats first and last names and adds to authors array + populates affiliations array
  foreach ($authorInfo as $authorLine) {
    // this is a HotCRP thing
    $author = Author::make_tabbed($authorLine);
    $authorObjects[] = $author;
    $name = $author->firstName . " " . $author->lastName;
    $entry = array("name" => $name,
                   "lastName" => $author->lastName,
                   "email" => $author->email,
                   "affiliation" => $author->affiliation);
    if ($author->has_orcid()) {
      $entry["orcid"] = $author->orcid;
    }
    $paper["authorlist"][] = $entry;
    $paper["authors"][] = $name;
    $paper["affiliations"][] = $author->affiliation;
  }
  setOrcidConfirmed($db, $authorObjects, $paper["authorlist"]);
  unset($paper["authorInformation"]);
  echo json_encode($paper, JSON_PRETTY_PRINT);
  $db = null;
} catch (PDOException $e) {
  showError('Database error: ' . $e->getMessage());
}
?>
