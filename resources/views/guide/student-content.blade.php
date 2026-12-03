{{-- Student guide text and pictures. Used by the public page (/guide/student) and the PDF download so they always match.
     Styling is embedded so it does not depend on the site's compiled CSS. Variables: $forPdf (bool) --}}
@php
    $council = config('app.title');
    $short = config('app.name');
    $portal = rtrim(config('generalutils.base_url'), '/');
    $helpEmail = config('app.email');
    $pdf = (bool) ($forPdf ?? false);
    // Pictures live in public/guide-images/student. The PDF needs the file on disk, the page needs a web address.
    $pic = function (string $name, string $caption) use ($pdf) {
        $file = public_path('guide-images/student/'.$name.'.png');
        if (! is_file($file)) {
            return '';
        }
        $src = $pdf ? $file : asset('guide-images/student/'.$name.'.png');

        return '<div class="shot"><img src="'.$src.'" alt="'.e($caption).'"><div class="cap">'.e($caption).'</div></div>';
    };
@endphp
<style>
    .guide { font-family: {{ $pdf ? 'Helvetica, Arial, sans-serif' : 'inherit' }}; color: #0f172a; line-height: 1.6; font-size: {{ $pdf ? '11px' : '16px' }}; }
    .guide h1 { font-size: 26px; margin: 0 0 6px; font-weight: 700; }
    .guide h2 { font-weight: 700; font-size: 20px; margin: 30px 0 8px; padding-bottom: 6px; border-bottom: 2px solid #0ea5e9; {{ $pdf ? 'page-break-after: avoid;' : '' }} }
    .guide h3 { font-weight: 700; font-size: 16px; margin: 20px 0 6px; color: #0369a1; }
    .guide p { margin: 8px 0; }
    .guide ul, .guide ol { margin: 8px 0 8px 22px; padding: 0; }
    .guide ul { list-style: disc; }
    .guide ol { list-style: decimal; }
    .guide li ul { list-style: circle; }
    .guide li { margin: 4px 0; }
    .guide .note { border-left: 4px solid #0ea5e9; background: #f0f9ff; padding: 10px 14px; margin: 14px 0; }
    .guide .warn { border-left: 4px solid #f59e0b; background: #fffbeb; padding: 10px 14px; margin: 14px 0; }
    .guide .toc { background: #f8fafc; border: 1px solid #e2e8f0; padding: 12px 18px; margin: 16px 0 6px; }
    .guide .toc ol { margin: 6px 0 0 18px; }
    .guide a { color: #0369a1; }
    .guide .sub { color: #475569; }
    .guide .shot { margin: 14px 0 18px; {{ $pdf ? 'page-break-inside: avoid;' : '' }} }
    .guide .shot img { width: 100%; border: 1px solid #cbd5e1; border-radius: 6px; }
    .guide .shot .cap { font-size: {{ $pdf ? '10px' : '13px' }}; color: #475569; margin-top: 4px; text-align: center; }
    .guide .badge { display: inline-block; background: #ef4444; color: #fff; font-weight: 700; border-radius: 10px; padding: 0 7px; font-size: {{ $pdf ? '10px' : '13px' }}; }
    .guide .steps { background: #f8fafc; border: 1px solid #e2e8f0; padding: 10px 16px; margin: 12px 0; }
</style>

<div class="guide">
    <h1>Student Guide</h1>
    <p class="sub">{{ $council }} ({{ $short }}) online portal: how to register as a student, pay your registration fee and download your registration certificate.</p>
    <p class="sub">Portal address: <strong>{{ $portal }}</strong></p>
    <p class="sub">In the pictures, a <span class="badge">1</span> <span class="badge">2</span> in a red box shows what to press, in order.</p>

    <div class="toc">
        <strong>In this guide</strong>
        <ol>
            <li><a href="#before">Before you start</a></li>
            <li><a href="#account">Create your account and sign in</a></li>
            <li><a href="#first">Your first sign-in</a></li>
            <li><a href="#profession">Add your profession</a></li>
            <li><a href="#qualification">Step 1: Add your qualification</a></li>
            <li><a href="#documents">Step 2: Upload your documents</a></li>
            <li><a href="#placement">Step 3: Add your placement</a></li>
            <li><a href="#pay">Step 4: Pay your registration fee</a></li>
            <li><a href="#approval">Approval and your registration number</a></li>
            <li><a href="#certificate">Download your certificate</a></li>
            <li><a href="#statement">Your financial statement</a></li>
            <li><a href="#help">Questions and problems</a></li>
        </ol>
    </div>

    <h2 id="before">1. Before you start</h2>
    <p>You need:</p>
    <ul>
        <li>A phone, tablet or computer with internet and a recent browser (Chrome, Edge, Firefox or Safari).</li>
        <li>An <strong>email address you can open</strong>.</li>
        <li>Your <strong>national ID or passport number</strong>.</li>
        <li>Your documents as clear scans or photos (PDF is best), each under <strong>10 MB</strong>: for example your ID, O and A Level certificates, student ID and university admission letter. The portal shows you the exact list.</li>
        <li>Details of the place where you are doing your placement, and your supervisor's name and contacts.</li>
    </ul>

    <h2 id="account">2. Create your account and sign in</h2>
    <h3>Create the account</h3>
    <ol>
        <li>Open <strong>{{ $portal }}</strong> and choose <strong>Register</strong>.</li>
        <li>Type your <strong>national ID</strong> in the box and press <strong>Search</strong>. This checks whether the Council already knows you.</li>
    </ol>
    {!! $pic('02-register-search', 'Type your ID number and press Search.') !!}
    <ol start="3">
        <li>If you are not found, the form asks for your details. Type your name, surname, email, phone number and a password (at least 8 characters, typed twice).</li>
        <li>In <strong>Account Type</strong> choose <strong>Student</strong>.</li>
        <li>Press <strong>Create Account</strong>.</li>
    </ol>
    {!! $pic('03-register-details', 'Fill in your details and choose Student as the account type.') !!}
    <div class="warn">Choose <strong>Student</strong> as the account type. Practitioners and students follow different steps.</div>

    <h3>Sign in</h3>
    <p>Choose <strong>Login</strong>. Type your <strong>email address</strong> and your password, then press <strong>Sign In</strong>. If you forget your password, press <em>Forgot password?</em> on this page.</p>
    {!! $pic('01-login', 'The login page.') !!}

    <h2 id="first">3. Your first sign-in</h2>
    <p>The first time you sign in, a <strong>Customer Registration</strong> window asks: <em>"Do you have a valid registration certificate?"</em></p>
    {!! $pic('04-first-signin', 'Students who are new to the Council choose No.') !!}
    <ul>
        <li><strong>No</strong> (most students): fill in your personal details (name, date of birth, gender, ID, nationality, address, phone) and press <strong>Submit</strong>.</li>
        <li><strong>Yes</strong>: only if the Council has registered you before. Enter your ID number so your record can be found.</li>
    </ul>
    {!! $pic('05-personal-details', 'Fill in your personal details and press Submit.') !!}
    <div class="note">You will see your <strong>Dashboard</strong> afterwards. Your customer number is shown at the top. It is not your registration number. Your registration number is given to you by the Council later (section 9).</div>

    <h2 id="profession">4. Add your profession</h2>
    <ol>
        <li>On your Dashboard, press <strong>Add Profession</strong> <span class="badge">1</span>.</li>
        <li>Choose your <strong>Profession</strong>, choose <strong>Student</strong> as the Customer Type, and choose your employment status. Fill in any other boxes shown, then press <strong>Save Profession</strong>.</li>
    </ol>
    {!! $pic('07-dashboard', 'Press Add Profession (1). Afterwards, press View details and make payment (2) to continue your steps.') !!}
    {!! $pic('08-add-profession', 'Choose the profession and Student as the customer type.') !!}
    <p>You are taken to your student page. It has four steps. Do them in order. Your work is saved, so you can stop and continue later. To come back, sign in and press <strong>View details and make payment</strong> on your profession.</p>

    <h2 id="qualification">5. Step 1: Add your qualification</h2>
    <ol>
        <li>Under <strong>1. My Qualification</strong> press <strong>Add Qualification</strong> <span class="badge">1</span>.</li>
        <li>Type the first letters of your <strong>institution</strong> and choose it from the list. If it is not there, choose <strong>Other</strong> and type the full name.</li>
        <li>Choose the <strong>qualification</strong>, your <strong>level</strong>, your <strong>grade</strong> (if you have one) and the <strong>start</strong> and <strong>end</strong> years, then press <strong>Save</strong>.</li>
    </ol>
    {!! $pic('09b-add-qualification-button', 'Press Add Qualification.') !!}
    {!! $pic('10-add-qualification', 'Choose your institution, qualification and level, then Save.') !!}
    <p>You can press the pencil to correct a qualification, or the bin to remove it.</p>

    <h2 id="documents">6. Step 2: Upload your documents</h2>
    <p>After you add a qualification, <strong>2. Required Documents</strong> shows every document you must upload. A red cross means it is still missing. A green tick means it is uploaded.</p>
    <ol>
        <li>Press <strong>Upload</strong> <span class="badge">1</span> next to a document.</li>
        <li>Choose the file from your phone or computer and press <strong>Upload</strong>.</li>
        <li>Repeat for every document until all are green ticks.</li>
    </ol>
    {!! $pic('11-documents', 'Press Upload next to each document that has a red cross.') !!}
    {!! $pic('12-upload-document', 'Choose the file and press Upload.') !!}
    <div class="note">Uploaded the wrong file? Press <strong>Remove</strong> next to the document and upload the correct one.</div>

    <h2 id="placement">7. Step 3: Add your placement</h2>
    <p>When all documents are uploaded, <strong>3. My Placements</strong> opens.</p>
    <ol>
        <li>Press <strong>Add Placement</strong> <span class="badge">1</span>.</li>
        <li>Type the company or hospital, your position, the start and end dates, and your supervisor's name, phone, email and position. Say whether your supervisor is registered with the Council and give their registration number if they are.</li>
        <li>Press <strong>Save</strong>.</li>
    </ol>
    {!! $pic('13a-placement-button', 'Press Add Placement.') !!}
    {!! $pic('13-add-placement', 'Fill in your placement and supervisor, then Save.') !!}

    <h2 id="pay">8. Step 4: Pay your registration fee</h2>
    <p>When your qualification, documents and placement are complete, <strong>4. My Registration and payments</strong> is ready.</p>
    <h3>Get your invoice</h3>
    <ol>
        <li>Press <strong>Generate Registration Invoice</strong> <span class="badge">1</span> at the top of the page.</li>
        <li>An invoice appears in the Registration table with the amount due.</li>
    </ol>
    {!! $pic('14-generate-invoice', 'Press Generate Registration Invoice.') !!}
    {!! $pic('15-invoice-created', 'Your invoice is shown with Settle invoice (1) and Attach Payment (2).') !!}

    <p>You can pay in either of two ways.</p>
    <h3>Way 1: Pay from your wallet</h3>
    <p>Use this if you have already paid money into the Council (for example through <strong>Online payments</strong>) and it shows in your wallet at the top of the page.</p>
    <ol>
        <li>Press <strong>Settle invoice</strong> <span class="badge">1</span>.</li>
        <li>Choose the currency and press <strong>Make payment</strong>.</li>
    </ol>
    {!! $pic('16-settle-invoice', 'Settle invoice. If your wallet is empty the portal tells you to pay at the bank.') !!}
    <div class="warn">If the box says <strong>Insufficient wallet balance</strong>, you have not paid yet, or the money has not reached your wallet. Use Way 2.</div>

    <h3>Way 2: Pay at the bank and send your proof of payment</h3>
    <ol>
        <li>Pay the amount on your invoice into the Council's bank account. Keep the bank slip or the transfer confirmation as a <strong>PDF</strong> (a clear photo can be saved as a PDF).</li>
        <li>On your invoice press <strong>Attach Payment</strong> <span class="badge">2</span>.</li>
        <li>Choose your proof of payment file. It appears in the list.</li>
        <li>Press <strong>Submit for receipting</strong>.</li>
    </ol>
    {!! $pic('17-attach-payment', 'Choose your proof of payment, then press Submit for receipting.') !!}
    <p>The page now says <em>"Proof of payment sent. Waiting for finance to confirm it."</em> The Council's finance office checks the payment and confirms it. You do not need to do anything else.</p>
    {!! $pic('18-proof-sent', 'Your proof is with the finance office.') !!}
    <div class="note">You can see your payments under <strong>Manual payments</strong> and <strong>Online payments</strong> in the menu on the left.</div>

    <h2 id="approval">9. Approval and your registration number</h2>
    <p>After payment, your registration is sent to the Council for approval. The page then shows:</p>
    <ul>
        <li><strong>Paid. Waiting for approval.</strong> The Council is reviewing your documents.</li>
        <li><strong>Paid and approved. Your registration number is being issued.</strong> You are approved. The Council now gives you your registration number. This is done by Council staff, not automatically, so it can take a short while.</li>
    </ul>
    {!! $pic('19-awaiting-approval', 'Paid. Waiting for approval.') !!}
    {!! $pic('20-awaiting-number', 'Approved. Your registration number is being issued.') !!}
    <div class="warn">If the Council rejects something, you are told why. Correct it (replace the document or fix the detail) and you can continue. You do not start again.</div>

    <h2 id="certificate">10. Download your certificate</h2>
    <p>Your certificate can be downloaded only when <strong>all three</strong> are true: your registration is <strong>approved</strong>, your invoice is <strong>paid</strong>, and your <strong>registration number has been issued</strong>.</p>
    <ol>
        <li>Sign in and press <strong>View details and certificate</strong> on your profession. (Your Dashboard card shows <strong>Registered</strong>.)</li>
        <li>In <strong>4. My Registration and payments</strong> press <strong>Download certificate</strong> <span class="badge">1</span>.</li>
        <li>Your certificate opens as a PDF. Save or print it.</li>
    </ol>
    {!! $pic('22-dashboard-registered', 'Your Dashboard shows Registered and your registration number.') !!}
    {!! $pic('21-download-certificate', 'Press Download certificate.') !!}
    <p>The <strong>certificate number</strong> in the table is a serial number for the year (for example 000001). It is different from your registration number, which is shown on your Dashboard.</p>

    <h2 id="statement">11. Your financial statement</h2>
    <p>To see what you have been invoiced and what you have paid:</p>
    <ol>
        <li>Press <strong>Statements</strong> in the menu on the left.</li>
        <li>Choose the dates and read <strong>Customer Statement</strong>. You can press <strong>Download PDF</strong> or <strong>Excel</strong>.</li>
        <li>To get the latest statement from the Council's accounts, press <strong>Refresh financial statement</strong> <span class="badge">1</span> and wait about a minute. It then shows with a <strong>Print</strong> button.</li>
    </ol>
    {!! $pic('23-statements', 'Statements: press Refresh financial statement for the latest figures.') !!}

    <h2 id="help">12. Questions and problems</h2>
    <table style="border-collapse:collapse;width:100%;margin:12px 0;">
        @foreach ([
            'I cannot see the Settle invoice button' => 'Complete Steps 1 to 3 first (qualification, all documents, placement), then press Generate Registration Invoice.',
            'It says Insufficient wallet balance' => 'You have not paid, or the money has not reached your wallet. Pay at the bank and use Attach Payment to send your proof.',
            'I paid but nothing changed' => 'The finance office confirms payments during working hours. The page says "Proof of payment sent" until they do.',
            'I cannot download my certificate' => 'It needs approval, a paid invoice and a registration number. The page tells you which one is missing.',
            'I forgot my password' => 'Press "Forgot password?" on the login page.',
            'I chose the wrong account type or profession' => 'Contact the Council. Staff can correct it for you.',
        ] as $q => $a)
            <tr><td style="border:1px solid #cbd5e1;padding:7px 10px;background:#f1f5f9;width:35%;vertical-align:top;"><strong>{{ $q }}</strong></td><td style="border:1px solid #cbd5e1;padding:7px 10px;vertical-align:top;">{{ $a }}</td></tr>
        @endforeach
    </table>
    @if ($helpEmail)
        <p>Still stuck? Write to <strong>{{ $helpEmail }}</strong> and give your name and customer number.</p>
    @endif
</div>
