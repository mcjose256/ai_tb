<?php
/**
 * Common Footer Template
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * Included at the bottom of every page
 */
?>
    </main> <!-- Close main-content from header.php -->
    </div> <!-- Close page-wrapper from header.php -->
    
    <!-- Footer Section -->
    <footer class="main-footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h4>TB AI Validation Platform</h4>
                    <p class="footer-description">
                        AI-Driven Sputum Analysis for Accurate and Reliable Laboratory-Based Tuberculosis Detection
                    </p>
                    <p class="footer-institution">
                        <i class="fas fa-hospital"></i> Mbarara Regional Referral Hospital<br>
                        <i class="fas fa-university"></i> Mbarara University of Science and Technology
                    </p>
                </div>
                
                <?php if (isLoggedIn()): ?>
                <div class="footer-section">
                    <h4>Quick Links</h4>
                    <ul class="footer-links">
                        <li><a href="/AI_TB/modules/dashboard/index.php">
                            <i class="fas fa-home"></i> Dashboard
                        </a></li>
                        
                        <?php if (canRead('patients')): ?>
                        <li><a href="/AI_TB/modules/patients/list.php">
                            <i class="fas fa-user-injured"></i> Patients
                        </a></li>
                        <?php endif; ?>
                        
                        <?php if (canRead('slides')): ?>
                        <li><a href="/AI_TB/modules/slides/list.php">
                            <i class="fas fa-microscope"></i> Slides
                        </a></li>
                        <?php endif; ?>
                        
                        <?php if (canRead('microscopy')): ?>
                        <li><a href="/AI_TB/modules/microscopy/list.php">
                            <i class="fas fa-eye"></i> Microscopy
                        </a></li>
                        <?php endif; ?>
                        
                        <?php if (canRead('ai_analysis')): ?>
                        <li><a href="/AI_TB/modules/ai_analysis/list.php">
                            <i class="fas fa-brain"></i> AI Analysis
                        </a></li>
                        <?php endif; ?>
                        
                        <?php if (isAdmin()): ?>
                        <li><a href="/AI_TB/modules/admin/users/list.php">
                            <i class="fas fa-user-cog"></i> Admin Panel
                        </a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <?php endif; ?>
                
                <div class="footer-section">
                    <h4>Study Information</h4>
                    <ul class="footer-info">
                        <li><strong>Study Period:</strong> January 2026 - December 2026</li>
                        <li><strong>Target Sample:</strong> 512 ZN-Stained Slides</li>
                        <li><strong>AI Models:</strong> ResNet & DenseNet</li>
                        <li><strong>Reference:</strong> Conventional ZN Microscopy</li>
                    </ul>
                </div>
            </div>
            
            <div class="footer-bottom">
                <div class="footer-copyright">
                    <p>&copy; <?php echo date('Y'); ?> Mbarara Regional Referral Hospital. All rights reserved.</p>
                    <p class="footer-version">
                        <i class="fas fa-code-branch"></i> Version 1.0 | 
                        TB AI Validation Study Platform
                    </p>
                </div>
                
                <?php if (isLoggedIn()): ?>
                <div class="footer-user-info">
                    <p>
                        <i class="fas fa-user"></i> Logged in as: <strong><?php echo htmlspecialchars(getCurrentUserName()); ?></strong> 
                        (<?php echo htmlspecialchars(getRoleName(getCurrentUserRole())); ?>)
                    </p>
                    <p class="footer-session">
                        <i class="fas fa-clock"></i> Session active | 
                        <a href="/AI_TB/modules/authentication/logout.php" style="color: #e74c3c;">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </p>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="footer-disclaimer">
                <p style="font-size: 0.85rem; color: #95a5a6; text-align: center; margin-top: 1rem;">
                    <i class="fas fa-info-circle"></i> 
                    This platform is for research purposes only. All data is handled in accordance with 
                    ethical guidelines and institutional review board approvals.
                </p>
            </div>
        </div>
    </footer>
    
    <!-- JavaScript Files -->
    <script src="/AI_TB/assets/js/main.js"></script>
    <script src="/AI_TB/assets/js/validation.js"></script>
    
    <!-- Additional page-specific JavaScript can be added here -->
    <?php if (isset($extraJS)): ?>
        <?php foreach ($extraJS as $jsFile): ?>
            <script src="<?php echo htmlspecialchars($jsFile); ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <!-- Inline JavaScript for footer interactions -->
    <script>
    // Add smooth scroll to top button
    window.addEventListener('scroll', function() {
        const scrollTop = document.documentElement.scrollTop || document.body.scrollTop;
        const scrollTopBtn = document.getElementById('scrollTopBtn');
        
        if (scrollTopBtn) {
            if (scrollTop > 300) {
                scrollTopBtn.style.display = 'block';
            } else {
                scrollTopBtn.style.display = 'none';
            }
        }
    });
    
    function scrollToTop() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    }
    </script>
    
    <!-- Scroll to Top Button -->
    <button id="scrollTopBtn" onclick="scrollToTop()" style="display: none; position: fixed; bottom: 20px; right: 20px; background: #667eea; color: white; border: none; border-radius: 50%; width: 50px; height: 50px; font-size: 20px; cursor: pointer; box-shadow: 0 4px 6px rgba(0,0,0,0.1); z-index: 1000;">
        <i class="fas fa-arrow-up"></i>
    </button>
    
    <style>
    /* Footer Styles */
    .main-footer {
        background: linear-gradient(135deg, #2d3748 0%, #1a202c 100%);
        color: #e2e8f0;
        padding: 3rem 0 1rem;
        margin-top: 4rem;
        border-top: 4px solid #667eea;
    }
    
    .footer-content {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 2rem;
        margin-bottom: 2rem;
    }
    
    .footer-section h4 {
        color: #fff;
        font-size: 1.1rem;
        margin-bottom: 1rem;
        border-bottom: 2px solid #667eea;
        padding-bottom: 0.5rem;
    }
    
    .footer-description {
        color: #cbd5e0;
        font-size: 0.9rem;
        line-height: 1.6;
        margin-bottom: 1rem;
    }
    
    .footer-institution {
        color: #a0aec0;
        font-size: 0.85rem;
        line-height: 1.8;
    }
    
    .footer-links {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    
    .footer-links li {
        margin-bottom: 0.75rem;
    }
    
    .footer-links a {
        color: #cbd5e0;
        text-decoration: none;
        font-size: 0.9rem;
        transition: color 0.3s ease;
    }
    
    .footer-links a:hover {
        color: #667eea;
    }
    
    .footer-info {
        list-style: none;
        padding: 0;
        margin: 0;
        color: #cbd5e0;
        font-size: 0.85rem;
    }
    
    .footer-info li {
        margin-bottom: 0.5rem;
        padding-left: 1rem;
        position: relative;
    }
    
    .footer-info li::before {
        content: "▸";
        position: absolute;
        left: 0;
        color: #667eea;
    }
    
    .footer-bottom {
        border-top: 1px solid #4a5568;
        padding-top: 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
    }
    
    .footer-copyright p {
        margin: 0.25rem 0;
        font-size: 0.9rem;
        color: #a0aec0;
    }
    
    .footer-version {
        color: #718096;
        font-size: 0.85rem;
    }
    
    .footer-user-info {
        text-align: right;
    }
    
    .footer-user-info p {
        margin: 0.25rem 0;
        font-size: 0.85rem;
        color: #cbd5e0;
    }
    
    .footer-session a {
        font-weight: 600;
        text-decoration: none;
    }
    
    .footer-session a:hover {
        text-decoration: underline;
    }
    
    #scrollTopBtn:hover {
        background: #764ba2;
        transform: translateY(-2px);
        box-shadow: 0 6px 12px rgba(0,0,0,0.2);
    }
    
    @media (max-width: 768px) {
        .footer-content {
            grid-template-columns: 1fr;
        }
        
        .footer-bottom {
            flex-direction: column;
            text-align: center;
        }
        
        .footer-user-info {
            text-align: center;
        }
    }
    </style>
</body>
</html>
<?php
// Close database connection if it exists
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>