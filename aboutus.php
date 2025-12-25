<?php
  include __DIR__ . '/header.php';
?>
      <section class="pagebanner"></section>

      <section class="section" id="about-accordion">
        <div class="container">
          <div class="section-title">
            <h2>Who We Are</h2>
            <p>Our organisations and mission</p>
          </div>

          <div class="accordion accordion-flush" id="orgAccordion">
            <!-- 1) Bharath Seva Sangh (open by default) -->
            <div class="accordion-item">
              <h2 class="accordion-header" id="headingBSS">
                <button
                  class="accordion-button"
                  type="button"
                  data-bs-toggle="collapse"
                  data-bs-target="#accBSS"
                  aria-expanded="true"
                  aria-controls="accBSS"
                >
                  Bharath Seva Sangh (BSS)
                </button>
              </h2>
              <div
                id="accBSS"
                class="accordion-collapse collapse show"
                aria-labelledby="headingBSS"
                data-bs-parent="#orgAccordion"
              >
                <div class="accordion-body">
                  <div class="row g-4 align-items-start">
                    <div class="col-12 col-lg-8">
                      <p class="lead mb-2">
                        Bharath Seva Sangh is a registered Indian
                        Non-Government, Non-Religious, Non-Profit, Social
                        Service Organization working on child rights, youth
                        support, and youth personality development across India.
                      </p>
                      <ul class="icon-list">
                        <li>
                          <i class="bi bi-flag"></i> Projects and activities
                          across multiple states.
                        </li>
                        <li>
                          <i class="bi bi-people"></i> Focus on children and
                          youth development.
                        </li>
                        <li>
                          <i class="bi bi-hand-thumbs-up"></i> Community-driven,
                          transparent, impact-first.
                        </li>
                      </ul>
                      <p class="mb-0">
                        As an NGO based in Bengaluru, we collaborate with
                        volunteers, donors, and partners to create lasting,
                        positive change.
                      </p>
                    </div>
                    <div class="col-12 col-lg-4">
                      <!-- Optional image/logo; replace src as needed -->
                      <img
                        src="assets/img/aboutus/history-min.png"
                        alt="Bharath Seva Sangh"
                        class="img-fluid rounded shadow-sm"
                      />
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- 2) Sampatthu -->
            <div class="accordion-item">
              <h2 class="accordion-header" id="headingSamp">
                <button
                  class="accordion-button collapsed"
                  type="button"
                  data-bs-toggle="collapse"
                  data-bs-target="#accSamp"
                  aria-expanded="false"
                  aria-controls="accSamp"
                >
                  Sampatthu
                </button>
              </h2>
              <div
                id="accSamp"
                class="accordion-collapse collapse"
                aria-labelledby="headingSamp"
                data-bs-parent="#orgAccordion"
              >
                <div class="accordion-body">
                  <div class="row g-4 align-items-start">
                    <div class="col-12 col-lg-5">
                      <img
                        src="assets/img/aboutus/history-min.png"
                        alt="Sampatthu"
                        class="img-fluid rounded shadow-sm"
                      />
                    </div>
                    <div class="col-12 col-lg-7">
                      <p class="lead">
                        SAMPATTHU is a shelter home for boys at Narayanananagar,
                        Bengaluru—an arm of Bharath Seva Sangh—providing a
                        family, education, values, and care free of cost.
                      </p>
                      <ul class="icon-list" style="list-style-type: none;">
                        <li>
                          <i class="bi bi-house-heart"></i> Four floors on 1200
                          sq ft land (3600 sq ft built-up).
                        </li>
                        <li>
                          <i class="bi bi-people"></i> Facilities for 15 boys
                          (currently 14; 6 from Govt. Rehabilitation Centre).
                        </li>
                        <li>
                          <i class="bi bi-mortarboard"></i> Education &
                          value-based upbringing to build responsible citizens.
                        </li>
                      </ul>
                      <div class="small text-muted">
                        Construction supported by corporates, MPLAD funds, and
                        public donations. SBI funded one floor (₹7.5 lakh). MPs
                        Sri Rama Jois and Smt B. Jayashree contributed ₹5 lakh
                        each (LADF). Inaugurated on 27 May 2012 by Sri
                        Hamsalekha.
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- 3) Santvana -->
            <div class="accordion-item">
              <h2 class="accordion-header" id="headingSant">
                <button
                  class="accordion-button collapsed"
                  type="button"
                  data-bs-toggle="collapse"
                  data-bs-target="#accSant"
                  aria-expanded="false"
                  aria-controls="accSant"
                >
                  Santvana
                </button>
              </h2>
              <div
                id="accSant"
                class="accordion-collapse collapse"
                aria-labelledby="headingSant"
                data-bs-parent="#orgAccordion"
              >
                <div class="accordion-body">
                  <div class="row g-4 align-items-start">
                    <div class="col-12 col-lg-5 order-lg-2">
                      <img
                        src="assets/img/aboutus/history-min.png"
                        alt="Santvana"
                        class="img-fluid rounded shadow-sm"
                      />
                    </div>
                    <div class="col-12 col-lg-7 order-lg-1">
                      <p class="lead">
                        Santvana (by BSS &amp; Vishwatreya Foundation) offers
                        Shelter, Security, Compassion and a dignified life to
                        elders and under-privileged boys.
                      </p>
                      <ul class="icon-list">
                        <li>
                          <i class="bi bi-heart-pulse"></i> Value-based
                          education, <em>Samskaara</em> & personality
                          development.
                        </li>
                        <li>
                          <i class="bi bi-shield-check"></i> Inclusive
                          hostel—open to all religions, castes, and creeds.
                        </li>
                        <li>
                          <i class="bi bi-people-fill"></i> 100+ volunteers;
                          100+ orphan boys sheltered in Sampatthu.
                        </li>
                      </ul>
                      <div class="small text-muted">
                        Every less-privileged boy is a potential asset to the
                        nation. Santvana intervenes with care, guidance and
                        respect—also supporting elders who served society
                        selflessly.
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <!-- /accordion -->
        </div>
      </section>

      <section id="people-and-support" class="section">
        <div class="container">
          <!-- Section Header -->
          <div class="section-title">
            <h2>Our Community</h2>
            <p>Together we build and serve</p>
          </div>

          <!-- Tabs -->
          <ul
            class="nav nav-pills justify-content-center gap-2 mb-4"
            id="communityTabs"
            role="tablist"
          >
            <li class="nav-item" role="presentation">
              <button
                class="btn btn-outline-success active"
                id="tab-management"
                data-bs-toggle="pill"
                data-bs-target="#pane-management"
                type="button"
                role="tab"
              >
                Management Committee
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button
                class="btn btn-outline-success"
                id="tab-team"
                data-bs-toggle="pill"
                data-bs-target="#pane-team"
                type="button"
                role="tab"
              >
                Team Members
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button
                class="btn btn-outline-success"
                id="tab-donations"
                data-bs-toggle="pill"
                data-bs-target="#pane-donations"
                type="button"
                role="tab"
              >
                Construction Donations
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button
                class="btn btn-outline-success"
                id="tab-helpers"
                data-bs-toggle="pill"
                data-bs-target="#pane-helpers"
                type="button"
                role="tab"
              >
                Helping Hands
              </button>
            </li>
          </ul>

          <div class="tab-content">
            <!-- Management: card grid -->
            <div
              class="tab-pane fade show active"
              id="pane-management"
              role="tabpanel"
              aria-labelledby="tab-management"
            >
              <div class="row g-4">
                <!-- Card -->
                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill" aria-hidden="true">MN</div>
                      <div>
                        <h5 class="card-title mb-1">Shri. M.C. Narayanappa</h5>
                        <span class="badge role-badge">Secretary</span>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Repeat cards for each member -->
                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill">SK</div>
                      <div>
                        <h5 class="card-title mb-1">Shri. S. L. Kanth</h5>
                        <span class="badge role-badge">Joint Secretary</span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill">SS</div>
                      <div>
                        <h5 class="card-title mb-1">
                          Smt. B. E. Seethalakshmi
                        </h5>
                        <span class="badge role-badge">Treasurer</span>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Members -->
                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill">DR</div>
                      <div>
                        <h5 class="card-title mb-1">Shri. D. S. Ramesh Babu</h5>
                        <span class="badge role-badge role-muted">Member</span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill">SR</div>
                      <div>
                        <h5 class="card-title mb-1">Smt. Srilatha Ramesh</h5>
                        <span class="badge role-badge role-muted">Member</span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill">VR</div>
                      <div>
                        <h5 class="card-title mb-1">
                          Shri. C. N. Vijaya Vittal Rao
                        </h5>
                        <span class="badge role-badge role-muted">Member</span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill">PA</div>
                      <div>
                        <h5 class="card-title mb-1">Shri. P. Anand</h5>
                        <span class="badge role-badge role-muted">Member</span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                  <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex align-items-center gap-3">
                      <div class="avatar-pill">KK</div>
                      <div>
                        <h5 class="card-title mb-1">
                          Shri. Krishnamoorthi H Kodlaya
                        </h5>
                        <span class="badge role-badge role-muted">Member</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Team: compact contact list -->
            <div
              class="tab-pane fade"
              id="pane-team"
              role="tabpanel"
              aria-labelledby="tab-team"
            >
              <div class="card border-0 shadow-sm">
                <div class="list-group list-group-flush">
                  <!-- One item -->
                  <div
                    class="list-group-item d-flex justify-content-between align-items-center"
                  >
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">B. E. Ramesh</div>
                        <small class="text-muted">9845539270</small>
                      </div>
                    </div>
                  </div>

                  <!-- Repeat for the rest -->
                  <div class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BG</div>
                      <div>
                        <div class="fw-semibold">B. E. Govinda</div>
                        <small class="text-muted">9167762988</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">K.Ramanna</div>
                        <small class="text-muted">9902088895</small>
                      </div>
                    </div>
                  </div>


                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">P.V.Chandra Shekar</div>
                        <small class="text-muted">9945700133</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Y.V.Prabhakar</div>
                        <small class="text-muted">9448993123</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Dr.Rajaram Kudali</div>
                        <small class="text-muted">7760807069</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Keshav Kulkarni</div>
                        <small class="text-muted">9448387853</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Smt.Srilatha Ramesh</div>
                        <small class="text-muted">8050945244</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Mallikarjun A Dodamani</div>
                        <small class="text-muted">9901855134</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">S.K.N.Swamy</div>
                        <small class="text-muted">9449866640</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Shekar</div>
                        <small class="text-muted">9880395532</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Sudhir</div>
                        <small class="text-muted">9972534841</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">S.Vijay Kumar</div>
                        <small class="text-muted">9843189962</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Venkatasubbaiah</div>
                        <small class="text-muted">9448970282</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">D.S. Ramesh Babu</div>
                        <small class="text-muted">9880473407</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">G.M.Nandeesha</div>
                        <small class="text-muted">9611662497</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">Dr. Sudhindra kumar T</div>
                        <small class="text-muted">9844326354</small>
                      </div>
                    </div>
                  </div>

                  <div  class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                      <div class="avatar-pill">BR</div>
                      <div>
                        <div class="fw-semibold">S.Shobhashree</div>
                        <small class="text-muted">9845419291</small>
                      </div>
                    </div>
                  </div>

                  <!-- Add remaining team exactly like above (numbers you provided) -->
                  <!-- ...for all names & numbers from your list... -->
                </div>
              </div>
            </div>

            <!-- Donations: table with total -->
            <div
              class="tab-pane fade"
              id="pane-donations"
              role="tabpanel"
              aria-labelledby="tab-donations"
            >
              <div class="card shadow-sm border-0">
                <div class="card-body">
                  <div
                    class="d-flex flex-wrap justify-content-between align-items-center mb-3"
                  >
                    <h5 class="mb-2 mb-sm-0">
                      Donations for Building Construction
                    </h5>
                    <!-- <div>
                      <span
                        class="badge bg-success-subtle text-success border border-success-subtle"
                        id="donation-count"
                        >0 donors</span
                      >
                      <span
                        class="badge bg-success text-white"
                        id="donation-total"
                        >Total: ₹0</span
                      >
                    </div> -->
                  </div>

                  <div class="table-responsive">
                    <table class="table table-hover align-middle">
                      <thead class="table-light">
                        <tr>
                          <th>Donor</th>
                          <th class="text-end">Amount (₹)</th>
                        </tr>
                      </thead>
                      <tbody id="donation-rows">
                        <tr data-amount="750000">
                          <td>State Bank of India</td>
                          <td class="text-end">7,50,000</td>
                        </tr>
                        <tr data-amount="750000">
                          <td>V.T.V. Infrastructure Management Pvt Ltd</td>
                          <td class="text-end">7,50,000</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>
                            Justice Dr. M. Rama Jois, Member of Parliament
                            (Rajya Sabha)
                          </td>
                          <td class="text-end">5,00,000</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>
                            Dr. B. Jayashree, Member of Parliament (Rajya Sabha)
                          </td>
                          <td class="text-end">5,00,000</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Shri Chandra Prakash Ramsisaria</td>
                          <td class="text-end">5,00,000</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>

                  <small class="text-muted"
                    >Thank you to every donor for strengthening our
                    mission.</small
                  >
                </div>
              </div>
            </div>

            <!-- Helpers: “chips” / badges -->
            <div
              class="tab-pane fade"
              id="pane-helpers"
              role="tabpanel"
              aria-labelledby="tab-helpers"
            >
              <div class="card shadow-sm border-0">
                <div class="card-body">
                  <div
                    class="d-flex flex-wrap justify-content-between align-items-center mb-3"
                  >
                    <h5 class="mb-2 mb-sm-0">
                      Names Of those who lent their helping hand Of Construction
                    </h5>
                  </div>

                  <div class="table-responsive">
                    <table class="table table-hover align-middle">
                      <thead class="table-light">
                        <tr>
                          <th>Name</th>
                        </tr>
                      </thead>
                      <tbody id="donation-rows">
                        <tr data-amount="750000">
                          <td>Shri M. Krishnappa MLA</td>
                        </tr>
                        <tr data-amount="750000">
                          <td>Shri M. Muniraju (Thulasi)</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Smt Sarala Shamaraju
                          </td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Shri H. Vamman Rao
                          </td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Shri Mariyan Goms</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Smt Manchamma &amp; children</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Listo Paints Private</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Karnataka Metal Company Limited</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Shri D. S. Ramesh Babu</td>
                        </tr>
                        <tr data-amount="500000">
                          <td>Shri Y. S. Ganesh</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>

          </div>
          <!-- /.tab-content -->
        </div>
      </section>

<?php include __DIR__ . '/footer.php'; ?>
