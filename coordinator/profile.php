<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Profile';
$activeNav = 'profile.php';
require '../includes/layout_top.php';
?>


    <!-- PAGE INTRO -->

    <section class="page-intro-card">

        <div>

            <p class="card-label">
                ACCOUNT INFORMATION
            </p>

            <h2>
                Academic Coordinator Profile
            </h2>

            <p>
                Manage your personal and account information.
            </p>

        </div>

        <div class="page-intro-icon">
            <i class="fas fa-user"></i>
        </div>

    </section>


    <!-- PROFILE CARD -->

    <section class="profile-page-card">

        <!-- BLUE COVER -->

        <div class="profile-cover"></div>


        <!-- PROFILE HEADER -->

        <div class="profile-header-content">

            <div class="profile-identity">

                <div class="profile-avatar-large">
                    <i class="fas fa-user"></i>
                </div>

                <div class="profile-name-area">

                    <h2 id="displayProfileName">
                        Coordinator Name
                    </h2>

                    <p>
                        Academic Coordinator
                    </p>

                </div>

            </div>


            <button type="button"
                    class="profile-edit-btn"
                    id="editProfileBtn"
                    onclick="enableProfileEdit()">

                <i class="fas fa-pen"></i>
                Edit Profile

            </button>

        </div>


        <!-- PROFILE INFORMATION -->

        <div class="profile-body">


            <div class="profile-section-title">

                <h3>Personal Information</h3>

                <p>
                    View and update your personal details.
                </p>

            </div>


            <div class="profile-form-grid">


                <!-- FULL NAME -->

                <div class="profile-field">

                    <label for="profileName">
                        Full Name
                    </label>

                    <input
                        type="text"
                        id="profileName"
                        value="Coordinator Name"
                        readonly>

                </div>


                <!-- EMAIL -->

                <div class="profile-field">

                    <label for="profileEmail">
                        Email Address
                    </label>

                    <input
                        type="email"
                        id="profileEmail"
                        value="coordinator@learnflow.lk"
                        readonly>

                </div>


                <!-- PHONE -->

                <div class="profile-field">

                    <label for="profilePhone">
                        Phone Number
                    </label>

                    <input
                        type="text"
                        id="profilePhone"
                        placeholder="Add phone number"
                        readonly>

                </div>


                <!-- ADDRESS -->

                <div class="profile-field">

                    <label for="profileAddress">
                        Address
                    </label>

                    <textarea
                        id="profileAddress"
                        placeholder="Add your address"
                        readonly></textarea>

                </div>


                <!-- ROLE -->

                <div class="profile-field">

                    <label>
                        Role
                    </label>

                    <div class="profile-role">
                        Academic Coordinator
                    </div>

                </div>


                <!-- ACCOUNT STATUS -->

                <div class="profile-field">

                    <label>
                        Account Status
                    </label>

                    <div class="profile-status">

                        <span class="profile-status-dot"></span>

                        Active

                    </div>

                </div>


            </div>


            <!-- SAVE / CANCEL -->

            <div class="profile-form-actions"
                 id="profileActions">


                <button type="button"
                        class="profile-cancel-btn"
                        onclick="cancelProfileEdit()">

                    <i class="fas fa-xmark"></i>
                    Cancel

                </button>


                <button type="button"
                        class="profile-save-btn"
                        onclick="saveProfileUI()">

                    <i class="fas fa-check"></i>
                    Save Changes

                </button>


            </div>


            <div class="profile-ui-note">

                <i class="fas fa-circle-info"></i>

                <span>
                    Profile editing is currently a user-interface
                    demonstration. Changes are not stored in the database.
                </span>

            </div>


        </div>

    </section>
<script>

const editableProfileFields = [
    "profileName",
    "profileEmail",
    "profilePhone",
    "profileAddress"
];

let originalProfileValues = {};


function enableProfileEdit() {

    editableProfileFields.forEach(function(id) {

        const field = document.getElementById(id);

        originalProfileValues[id] = field.value;

        field.removeAttribute("readonly");

        field.parentElement.classList.add("editing");

    });


    document.getElementById("editProfileBtn").style.display = "none";

    document.getElementById("profileActions")
            .classList.add("show");
}


function cancelProfileEdit() {

    editableProfileFields.forEach(function(id) {

        const field = document.getElementById(id);

        field.value = originalProfileValues[id];

        field.setAttribute("readonly", true);

        field.parentElement.classList.remove("editing");

    });


    document.getElementById("editProfileBtn").style.display = "inline-flex";

    document.getElementById("profileActions")
            .classList.remove("show");
}


function saveProfileUI() {

    editableProfileFields.forEach(function(id) {

        const field = document.getElementById(id);

        field.setAttribute("readonly", true);

        field.parentElement.classList.remove("editing");

    });


    const newName = document.getElementById("profileName").value;

    if (newName.trim() !== "") {

        document.getElementById("displayProfileName").textContent = newName;

    }


    document.getElementById("editProfileBtn").style.display = "inline-flex";

    document.getElementById("profileActions")
            .classList.remove("show");

}

</script>
<?php require '../includes/layout_bottom.php'; ?>
