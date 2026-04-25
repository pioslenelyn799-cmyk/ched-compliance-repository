#!/usr/bin/env python3
"""
Generate System Architectural Design diagrams as images
Uses matplotlib to create professional architecture diagrams
"""

import matplotlib.pyplot as plt
import matplotlib.patches as mpatches
from matplotlib.patches import FancyBboxPatch, FancyArrowPatch, Circle, Rectangle
import matplotlib.lines as mlines
from matplotlib.collections import PatchCollection
import numpy as np

plt.rcParams['font.family'] = 'sans-serif'
plt.rcParams['font.size'] = 10

def draw_high_level_architecture():
    """High-Level Architecture Diagram"""
    fig, ax = plt.subplots(1, 1, figsize=(14, 10))
    ax.set_xlim(0, 14)
    ax.set_ylim(0, 10)
    ax.set_aspect('equal')
    ax.axis('off')
    
    title = "CHED Compliance Management System - High-Level Architecture"
    ax.text(7, 9.5, title, ha='center', fontsize=16, fontweight='bold')
    
    # Client Layer
    client_box = FancyBboxPatch((0.5, 7), 3, 1.5, boxstyle="round,pad=0.05", 
                                 facecolor='#e3f2fd', edgecolor='#1976d2', linewidth=2)
    ax.add_patch(client_box)
    ax.text(2, 8, "Web Browser", ha='center', va='center', fontsize=12, fontweight='bold')
    ax.text(2, 7.5, "(Client)", ha='center', va='center', fontsize=10, color='#666')
    
    # Web Server Layer
    web_box = FancyBboxPatch((4.5, 7), 3, 1.5, boxstyle="round,pad=0.05",
                              facecolor='#fff3e0', edgecolor='#f57c00', linewidth=2)
    ax.add_patch(web_box)
    ax.text(6, 8, "Apache HTTP", ha='center', va='center', fontsize=12, fontweight='bold')
    ax.text(6, 7.5, "Server", ha='center', va='center', fontsize=10, color='#666')
    
    php_box = FancyBboxPatch((8, 7), 3, 1.5, boxstyle="round,pad=0.05",
                            facecolor='#fff3e0', edgecolor='#f57c00', linewidth=2)
    ax.add_patch(php_box)
    ax.text(9.5, 8, "PHP 8.x", ha='center', va='center', fontsize=12, fontweight='bold')
    ax.text(9.5, 7.5, "Application", ha='center', va='center', fontsize=10, color='#666')
    
    # Arrow from client to web
    ax.annotate('', xy=(4.5, 7.75), xytext=(3.5, 7.75),
               arrowprops=dict(arrowstyle='->', lw=2, color='#1976d2'))
    
    # Arrow from web to php
    ax.annotate('', xy=(8, 7.75), xytext=(7.5, 7.75),
               arrowprops=dict(arrowstyle='->', lw=2, color='#f57c00'))
    
    # Application Layer - Boxes
    apps = [
        ('Auth', '#e8f5e9', '#388e3c'),
        ('Upload', '#e8f5e9', '#388e3c'),
        ('Review', '#e8f5e9', '#388e3c'),
        ('Notify', '#e8f5e9', '#388e3c'),
        ('Report', '#e8f5e9', '#388e3c')
    ]
    
    app_start_x = 1
    for i, (name, fc, ec) in enumerate(apps):
        box = FancyBboxPatch((app_start_x + i*2.5, 4.5), 2.2, 1.8, boxstyle="round,pad=0.05",
                            facecolor=fc, edgecolor=ec, linewidth=2)
        ax.add_patch(box)
        ax.text(app_start_x + i*2.5 + 1.1, 5.4, name, ha='center', va='center', 
                fontsize=11, fontweight='bold')
    
    # PHP to Apps arrows
    for i in range(5):
        ax.annotate('', xy=(app_start_x + i*2.5 + 1.1, 6.3), xytext=(9.5, 7),
                   arrowprops=dict(arrowstyle='->', lw=1.5, color='#388e3c', 
                   connectionstyle='arc3,rad=0.2'))
    
    # Data Layer
    mysql_box = FancyBboxPatch((1, 1.5), 3.5, 2, boxstyle="round,pad=0.05",
                               facecolor='#f3e5f5', edgecolor='#7b1fa2', linewidth=2)
    ax.add_patch(mysql_box)
    ax.text(2.75, 2.8, "MySQL", ha='center', va='center', fontsize=12, fontweight='bold')
    ax.text(2.75, 2.2, "Database", ha='center', va='center', fontsize=10, color='#666')
    
    fs_box = FancyBboxPatch((5.5, 1.5), 3.5, 2, boxstyle="round,pad=0.05",
                           facecolor='#fff9c4', edgecolor='#f9a825', linewidth=2)
    ax.add_patch(fs_box)
    ax.text(7.25, 2.8, "File System", ha='center', va='center', fontsize=12, fontweight='bold')
    ax.text(7.25, 2.2, "/uploads", ha='center', va='center', fontsize=10, color='#666')
    
    log_box = FancyBboxPatch((10, 1.5), 3, 2, boxstyle="round,pad=0.05",
                            facecolor='#eceff1', edgecolor='#607d8b', linewidth=2)
    ax.add_patch(log_box)
    ax.text(11.5, 2.8, "Logs", ha='center', va='center', fontsize=12, fontweight='bold')
    ax.text(11.5, 2.2, "/logs", ha='center', va='center', fontsize=10, color='#666')
    
    # Arrows from apps to data
    for i in range(5):
        start_x = app_start_x + i*2.5 + 1.1
        ax.annotate('', xy=(2.75, 3.5), xytext=(start_x, 4.5),
                   arrowprops=dict(arrowstyle='->', lw=1.5, color='#7b1fa2',
                   connectionstyle='arc3,rad=-0.2'))
    
    # External Services
    smtp_box = FancyBboxPatch((11.5, 4.5), 2, 1.5, boxstyle="round,pad=0.05",
                              facecolor='#ffebee', edgecolor='#d32f2f', linewidth=2)
    ax.add_patch(smtp_box)
    ax.text(12.5, 5.4, "Email", ha='center', va='center', fontsize=11, fontweight='bold')
    ax.text(12.5, 4.9, "SMTP", ha='center', va='center', fontsize=9, color='#666')
    
    ax.annotate('', xy=(11.5, 5.2), xytext=(8, 5.8),
                arrowprops=dict(arrowstyle='->', lw=1.5, color='#d32f2f'))
    
    # Layer labels
    ax.text(0.3, 7.7, "Client", fontsize=9, fontweight='bold', color='#1976d2', rotation=90)
    ax.text(4.3, 7.7, "Web Server", fontsize=9, fontweight='bold', color='#f57c00', rotation=90)
    ax.text(1, 4.3, "Application Layer", fontsize=9, fontweight='bold', color='#388e3c', rotation=90)
    ax.text(0.8, 1.3, "Data Layer", fontsize=9, fontweight='bold', color='#7b1fa2', rotation=90)
    
    plt.tight_layout()
    plt.savefig('architecture_diagram_high_level.png', dpi=150, bbox_inches='tight',
               facecolor='white', edgecolor='none')
    print("Created: architecture_diagram_high_level.png")
    plt.close()

def draw_system_components():
    """System Components Diagram"""
    fig, ax = plt.subplots(1, 1, figsize=(16, 12))
    ax.set_xlim(0, 16)
    ax.set_ylim(0, 12)
    ax.axis('off')
    
    ax.text(8, 11.5, "System Component Architecture", ha='center', fontsize=16, fontweight='bold')
    
    modules = [
        ("1. AUTHENTICATION &\nAUTHORIZATION", 1, 9.5, '#e3f2fd', '#1565c0', [
            "Login/Logout", "Session Management", "RBAC", "CSRF Protection"
        ]),
        ("2. USER MANAGEMENT", 4.5, 9.5, '#e8f5e9', '#2e7d32', [
            "Admin Dashboard", "Dept Management", "User Accounts", "Audit Trail"
        ]),
        ("3. REQUIREMENTS\nMANAGEMENT", 8, 9.5, '#fff3e0', '#e65100', [
            "Dept Requirements", "PH Requirements", "Assignment", "Deadlines"
        ]),
        ("4. DOCUMENT\nMANAGEMENT", 11.5, 9.5, '#f3e5f5', '#7b1fa2', [
            "File Upload", "Version Control", "Storage", "Archive"
        ]),
        ("5. REVIEW\nWORKFLOW", 1, 6, '#ffebee', '#c62828', [
            "PH Review", "Forward to Admin", "Admin Approval", "Rejection"
        ]),
        ("6. NOTIFICATION\nSYSTEM", 4.5, 6, '#fff9c4', '#f9a825', [
            "In-App Alerts", "Email Notices", "Status Updates", "Reminders"
        ]),
        ("7. REPORTING &\nANALYTICS", 8, 6, '#eceff1', '#455a64', [
            "Dashboard", "Compliance Stats", "CSV Export", "Audit Reports"
        ]),
    ]
    
    for title, x, y, fc, ec, items in modules:
        box = FancyBboxPatch((x, y-2.2), 3.3, 2.4, boxstyle="round,pad=0.05",
                        facecolor=fc, edgecolor=ec, linewidth=2)
        ax.add_patch(box)
        ax.text(x+1.65, y-0.3, title, ha='center', va='center', 
                fontsize=10, fontweight='bold', wrap=True)
        
        for j, item in enumerate(items):
            ax.text(x+0.2, y-0.8-j*0.35, f"• {item}", fontsize=8, color='#333')
    
    # Core components box at bottom right
    core_box = FancyBboxPatch((11.5, 5), 3.5, 3.5, boxstyle="round,pad=0.05",
                           facecolor='#e0f7fa', edgecolor='#00838f', linewidth=3)
    ax.add_patch(core_box)
    ax.text(13.25, 7.8, "CORE", ha='center', fontsize=12, fontweight='bold')
    ax.text(13.25, 7.3, "Database", ha='center', fontsize=9)
    ax.text(13.25, 6.8, "config.php", ha='center', fontsize=9)
    ax.text(13.25, 6.3, "API Layer", ha='center', fontsize=9)
    ax.text(13.25, 5.8, "Security", ha='center', fontsize=9)
    ax.text(13.25, 5.3, "Utils", ha='center', fontsize=9)
    
    # Bottom modules
    bt_modules = [
        ("Security Layers", 1, 3.5, '#263238', '#4fc3f7'),
        ("API Structure", 5, 3.5, '#263238', '#4fc3f7'),
        ("Config", 9, 3.5, '#263238', '#4fc3f7'),
    ]
    
    for title, x, y, fc, ec in bt_modules:
        box = FancyBboxPatch((x, y-1.5), 3, 1.8, boxstyle="round,pad=0.05",
                          facecolor=fc, edgecolor=ec, linewidth=2)
        ax.add_patch(box)
        ax.text(x+1.5, y-0.4, title, ha='center', fontsize=11, fontweight='bold', color='white')
    
    plt.tight_layout()
    plt.savefig('architecture_diagram_components.png', dpi=150, bbox_inches='tight',
               facecolor='white', edgecolor='none')
    print("Created: architecture_diagram_components.png")
    plt.close()

def draw_infrastructure():
    """Infrastructure Deployment Diagram"""
    fig, ax = plt.subplots(1, 1, figsize=(14, 10))
    ax.set_xlim(0, 14)
    ax.set_ylim(0, 10)
    ax.set_aspect('equal')
    ax.axis('off')
    
    ax.text(7, 9.3, "Infrastructure & Deployment Architecture", ha='center', 
            fontsize=16, fontweight='bold')
    
    # Internet cloud
    cloud = FancyBboxPatch((0.5, 7.5), 3, 1.5, boxstyle="round,pad=0.05",
                          facecolor='#e1f5fe', edgecolor='#0288d1', linewidth=2)
    ax.add_patch(cloud)
    ax.text(2, 8.4, "INTERNET", ha='center', fontsize=10, fontweight='bold')
    ax.text(2, 7.9, "Users", ha='center', fontsize=9, color='#666')
    
    # Arrow to firewall
    ax.annotate('', xy=(4, 8), xytext=(3.5, 8),
               arrowprops=dict(arrowstyle='->', lw=2, color='#0288d1'))
    
    # Firewall
    fw = FancyBboxPatch((4, 7.2), 1.5, 1.6, boxstyle="round,pad=0.05",
                      facecolor='#fff9c4', edgecolor='#f57f17', linewidth=2)
    ax.add_patch(fw)
    ax.text(4.75, 8.2, "Firewall", ha='center', fontsize=10, fontweight='bold')
    ax.text(4.75, 7.7, "Port 443/80", ha='center', fontsize=8, color='#666')
    
    # DMZ arrow
    ax.annotate('', xy=(5.5, 8), xytext=(5.5, 7.2),
               arrowprops=dict(arrowstyle='->', lw=2, color='#f57f17'))
    
    # App Server box
    app_srv = FancyBboxPatch((4, 4.5), 6, 2.5, boxstyle="round,pad=0.05",
                           facecolor='#e8f5e9', edgecolor='#388e3c', linewidth=2)
    ax.add_patch(app_srv)
    ax.text(7, 6.5, "Application Server", ha='center', fontsize=12, fontweight='bold')
    ax.text(7, 6, "Apache 2.4 + PHP 8.x", ha='center', fontsize=10, color='#333')
    ax.text(7, 5.5, "XAMPP/WAMP", ha='center', fontsize=9, color='#666')
    
    # Web Container sub-box
    web_sub = FancyBboxPatch((4.3, 4.7), 2.5, 1.5, boxstyle="round,pad=0.02",
                           facecolor='#fff', edgecolor='#388e3c', linewidth=1)
    ax.add_patch(web_sub)
    ax.text(5.55, 5.65, "Apache", ha='center', fontsize=9, fontweight='bold')
    ax.text(5.55, 5.15, "Web Container", ha='center', fontsize=8)
    
    php_sub = FancyBboxPatch((7.2, 4.7), 2.5, 1.5, boxstyle="round,pad=0.02",
                          facecolor='#fff', edgecolor='#388e3c', linewidth=1)
    ax.add_patch(php_sub)
    ax.text(8.45, 5.65, "PHP 8.x", ha='center', fontsize=9, fontweight='bold')
    ax.text(8.45, 5.15, "Application", ha='center', fontsize=8)
    
    # Arrows to app server
    ax.annotate('', xy=(5.5, 6.7), xytext=(5.5, 7.2),
               arrowprops=dict(arrowstyle='->', lw=2, color='#388e3c'))
    
    # DB Server
    db_box = FancyBboxPatch((11, 4.5), 2.5, 2.5, boxstyle="round,pad=0.05",
                           facecolor='#f3e5f5', edgecolor='#7b1fa2', linewidth=2)
    ax.add_patch(db_box)
    ax.text(12.25, 6.5, "Database", ha='center', fontsize=12, fontweight='bold')
    ax.text(12.25, 6, "MySQL 8.0", ha='center', fontsize=10, color='#333')
    ax.text(12.25, 5.5, "InnoDB", ha='center', fontsize=9, color='#666')
    
    ax.annotate('', xy=(10, 5.3), xytext=(10, 5.75),
               arrowprops=dict(arrowstyle='->', lw=2, color='#7b1fa2'))
    
    # Storage
    storages = [
        (1, 2, "Uploads\nDocument Files", '#fff9c4', '#f9a825'),
        (4, 2, "Logs\nSystem Logs", '#eceff1', '#607d8b'),
        (7, 2, "Backups\nDatabase", '#e8f5e9', '#388e3c'),
    ]
    
    for x, y, label, fc, ec in storages:
        st_box = FancyBboxPatch((x, 1.3), 2.5, 1.5, boxstyle="round,pad=0.05",
                           facecolor=fc, edgecolor=ec, linewidth=2)
        ax.add_patch(st_box)
        ax.text(x+1.25, 2.2, label, ha='center', fontsize=9, fontweight='bold')
    
    # Arrows from app to storage
    for i, (x, y, _, _, _) in enumerate(storages):
        ax.annotate('', xy=(x+1.25, 2.8), xytext=(5+i*1.2, 4.5),
                  arrowprops=dict(arrowstyle='->', lw=1.5, color=ec))
    
    # External Services
    ext = FancyBboxPatch((11, 1.3), 2.5, 1.5, boxstyle="round,pad=0.05",
                      facecolor='#ffebee', edgecolor='#d32f2f', linewidth=2)
    ax.add_patch(ext)
    ax.text(12.25, 2.2, "Email", ha='center', fontsize=10, fontweight='bold')
    ax.text(12.25, 1.8, "SMTP", ha='center', fontsize=8, color='#666')
    
    ax.annotate('', xy=(12.25, 2.8), xytext=(12.25, 3.5),
               arrowprops=dict(arrowstyle='->', lw=1.5, color='#d32f2f'))
    
    plt.tight_layout()
    plt.savefig('architecture_diagram_infrastructure.png', dpi=150, bbox_inches='tight',
               facecolor='white', edgecolor='none')
    print("Created: architecture_diagram_infrastructure.png")
    plt.close()

def draw_security_architecture():
    """Security Architecture Diagram"""
    fig, ax = plt.subplots(1, 1, figsize=(12, 10))
    ax.set_xlim(0, 12)
    ax.set_ylim(0, 10)
    ax.axis('off')
    
    ax.text(6, 9.3, "Security Architecture", ha='center', fontsize=16, fontweight='bold')
    
    layers = [
        ("TRANSPORT LAYER", 1, 7.5, '#e3f2fd', '#1976d2', [
            "HTTPS (SSL/TLS)", "Secure Cookies", "TLS 1.2+"
        ]),
        ("APPLICATION LAYER", 1, 5, '#e8f5e9', '#388e3c', [
            "CSRF Tokens", "Session Security", "Input Sanitization"
        ]),
        ("DATABASE LAYER", 1, 2.5, '#f3e5f5', '#7b1fa2', [
            "PDO Prepared Stmts", "SQL Injection Prev", "Role-Based Access"
        ]),
        ("FILE SECURITY", 8, 5, '#fff3e0', '#f57c00', [
            "File Type Check", "MIME Validation", "Secure Storage"
        ]),
    ]
    
    for title, x, y, fc, ec, items in layers:
        box = FancyBboxPatch((x, y-1.8), 3.5, 2.2, boxstyle="round,pad=0.05",
                           facecolor=fc, edgecolor=ec, linewidth=2)
        ax.add_patch(box)
        ax.text(x+1.75, y-0.2, title, ha='center', fontsize=11, fontweight='bold')
        
        for j, item in enumerate(items):
            ax.text(x+0.2, y-0.7-j*0.35, f"• {item}", fontsize=9, color='#333')
    
    # Shield icon
    shield = FancyBboxPatch((7, 7.5), 3.5, 1.8, boxstyle="round,pad=0.05",
                          facecolor='#ffebee', edgecolor='#d32f2f', linewidth=3)
    ax.add_patch(shield)
    ax.text(8.75, 8.6, "SHIELD", ha='center', fontsize=14, fontweight='bold', color='#d32f2f')
    ax.text(8.75, 8, "CSRF Protection", ha='center', fontsize=10)
    ax.text(8.75, 7.5, "Audit Logging", ha='center', fontsize=10)
    
    # Summary box at bottom
    summary = FancyBboxPatch((7, 2), 4.2, 2.2, boxstyle="round,pad=0.05",
                            facecolor='#263238', edgecolor='#4fc3f7', linewidth=2)
    ax.add_patch(summary)
    ax.text(9.1, 3.8, "Implemented", ha='center', fontsize=11, fontweight='bold', color='white')
    ax.text(9.1, 3.3, "CSRF: Token-based", ha='center', fontsize=9, color='#81d4fa')
    ax.text(9.1, 2.8, "Sessions: HttpOnly", ha='center', fontsize=9, color='#81d4fa')
    ax.text(9.1, 2.3, "Password: Bcrypt", ha='center', fontsize=9, color='#81d4fa')
    
    plt.tight_layout()
    plt.savefig('architecture_diagram_security.png', dpi=150, bbox_inches='tight',
               facecolor='white', edgecolor='none')
    print("Created: architecture_diagram_security.png")
    plt.close()

def draw_data_flow():
    """Data Flow Architecture"""
    fig, ax = plt.subplots(1, 1, figsize=(14, 10))
    ax.set_xlim(0, 14)
    ax.set_ylim(0, 10)
    ax.set_aspect('equal')
    ax.axis('off')
    
    ax.text(7, 9.3, "Data Flow Architecture", ha='center', fontsize=16, fontweight='bold')
    
    # Actors (top row)
    actors = [('Teacher', 1, '#e3f2fd'), ('Program Head', 5.5, '#fff3e0'), ('Admin', 10, '#e8f5e9')]
    for name, x, fc in actors:
        box = FancyBboxPatch((x, 7.5), 2.5, 1.3, boxstyle="round,pad=0.05",
                          facecolor=fc, edgecolor='#333', linewidth=2)
        ax.add_patch(box)
        ax.text(x+1.25, 8.25, name, ha='center', fontsize=11, fontweight='bold')
    
    # Process Box (middle)
    proc = FancyBboxPatch((5, 5), 4, 2, boxstyle="round,pad=0.05",
                        facecolor='#fff', edgecolor='#1976d2', linewidth=3)
    ax.add_patch(proc)
    ax.text(7, 6.7, "CHED Compliance", ha='center', fontsize=14, fontweight='bold')
    ax.text(7, 6.2, "Application", ha='center', fontsize=11, color='#666')
    ax.text(7, 5.7, "PHP + MySQL", ha='center', fontsize=10, color='#999')
    
    # Arrows to process
    for name, x, _ in actors:
        ax.annotate('', xy=(x+1.25, 6.3), xytext=(x+1.25, 7),
                   arrowprops=dict(arrowstyle='->', lw=2, color='#1976d2'))
    
    # Data Stores (bottom row)
    stores = [
        (1, 'users', '#f3e5f5'),
        (4, 'documents', '#e8f5e9'),
        (7, 'requirements', '#fff9c4'),
        (10, 'audit_trail', '#eceff1'),
    ]
    
    for x, label, fc in stores:
        box = FancyBboxPatch((x-0.3, 1.3), 2.6, 1.5, boxstyle="round,pad=0.05",
                          facecolor=fc, edgecolor='#333', linewidth=2)
        ax.add_patch(box)
        ax.text(x+1, 2.2, label, ha='center', fontsize=10, fontweight='bold')
    
    # Arrows from process to stores
    for x, label, _ in stores:
        ax.annotate('', xy=(x+1, 2.8), xytext=(x+1, 4.2),
                  arrowprops=dict(arrowstyle='->', lw=1.5, color='#555',
                  connectionstyle='arc3,rad=0.2'))
    
    # External services
    ext = FancyBboxPatch((10.5, 3.8), 2.5, 1.2, boxstyle="round,pad=0.05",
                      facecolor='#ffebee', edgecolor='#d32f2f', linewidth=2)
    ax.add_patch(ext)
    ax.text(11.75, 4.5, "Email", ha='center', fontsize=10, fontweight='bold')
    
    ax.annotate('', xy=(11.5, 4.6), xytext=(9, 5),
               arrowprops=dict(arrowstyle='->', lw=1.5, color='#d32f2f'))
    
    plt.tight_layout()
    plt.savefig('architecture_diagram_data_flow.png', dpi=150, bbox_inches='tight',
               facecolor='white', edgecolor='none')
    print("Created: architecture_diagram_data_flow.png")
    plt.close()

def draw_workflow():
    """Document Workflow Diagram"""
    fig, ax = plt.subplots(1, 1, figsize=(14, 8))
    ax.set_xlim(0, 14)
    ax.set_ylim(0, 8)
    ax.set_aspect('equal')
    ax.axis('off')
    
    ax.text(7, 7.5, "Document Workflow Process", ha='center', fontsize=16, fontweight='bold')
    
    # Workflow steps
    steps = [
        (1, 'Submit', '#e3f2fd', '#1976d2'),
        (3.5, 'Pending\nPH', '#fff3e0', '#f57c00'),
        (6, 'Review\nPH', '#fff3e0', '#f57c00'),
        (8.5, 'Forward\nAdmin', '#e8f5e9', '#388e3c'),
        (11, 'Admin\nReview', '#e8f5e9', '#388e3c'),
        (13, 'Approved', '#c8e6c9', '#2e7d32'),
    ]
    
    for x, label, fc, ec in steps:
        box = FancyBboxPatch((x-0.6, 3.8), 1.8, 1.6, boxstyle="round,pad=0.05",
                        facecolor=fc, edgecolor=ec, linewidth=2)
        ax.add_patch(box)
        ax.text(x+0.3, 5, label, ha='center', va='center', fontsize=9, fontweight='bold')
    
    # Arrows between steps
    for i in range(len(steps)-1):
        x1 = steps[i][0] + 0.6
        x2 = steps[i+1][0] - 0.6
        ax.annotate('', xy=(x2, 4.6), xytext=(x1, 4.6),
                 arrowprops=dict(arrowstyle='->', lw=2, color='#333'))
    
    # Rejection path
    ax.annotate('', xy=(9.5, 3.8), xytext=(9.5, 3),
               arrowprops=dict(arrowstyle='->', lw=2, color='#d32f2f', linestyle='--'))
    
    reject_box = FancyBboxPatch((8.5, 1.5), 2, 1, boxstyle="round,pad=0.05",
                              facecolor='#ffcdd2', edgecolor='#d32f2f', linewidth=2)
    ax.add_patch(reject_box)
    ax.text(9.5, 2.1, "Rejected", ha='center', fontsize=9, fontweight='bold', color='#d32f2f')
    
    # Feedback arrow back to submit
    ax.annotate('', xy=(2, 4.6), xytext=(1.5, 2),
              arrowprops=dict(arrowstyle='->', lw=1.5, color='#d32f2f',
              connectionstyle='arc3,rad=0.3'))
    
    # Legend / Status colors
    legend_y = 1
    ax.add_patch(plt.Rectangle((0.5, 0.3), 0.3, 0.3, facecolor='#e3f2fd', edgecolor='#1976d2'))
    ax.text(1, 0.5, "Pending", fontsize=8)
    
    ax.add_patch(plt.Rectangle((2.5, 0.3), 0.3, 0.3, facecolor='#fff3e0', edgecolor='#f57c00'))
    ax.text(3, 0.5, "In Review", fontsize=8)
    
    ax.add_patch(plt.Rectangle((4.5, 0.3), 0.3, 0.3, facecolor='#c8e6c9', edgecolor='#2e7d32'))
    ax.text(5, 0.5, "Approved", fontsize=8)
    
    ax.add_patch(plt.Rectangle((6.5, 0.3), 0.3, 0.3, facecolor='#ffcdd2', edgecolor='#d32f2f'))
    ax.text(7, 0.5, "Rejected", fontsize=8)
    
    plt.tight_layout()
    plt.savefig('architecture_diagram_workflow.png', dpi=150, bbox_inches='tight',
               facecolor='white', edgecolor='none')
    print("Created: architecture_diagram_workflow.png")
    plt.close()

def create_summary_image():
    """Create a complete architecture summary image"""
    fig, ax = plt.subplots(1, 1, figsize=(16, 12))
    ax.set_xlim(0, 16)
    ax.set_ylim(0, 12)
    ax.axis('off')
    
    # Title
    ax.text(8, 11.5, "CHED Compliance System - Complete Architecture Summary", 
           ha='center', fontsize=18, fontweight='bold')
    ax.text(8, 11, "System Architectural Design Overview", 
           ha='center', fontsize=12, color='#666')
    
    # Main sections - Grid layout
    sections = [
        # (x, y, width, height, title, color, items)
        (0.5, 7.5, 4.5, 3.5, "User Roles", '#e3f2fd', [
            "Admin - System management",
            "Program Head - Department", 
            "Teacher - Document submit"
        ]),
        (5.5, 7.5, 4.5, 3.5, "Tech Stack", '#e8f5e9', [
            "PHP 8.x - Backend",
            "MySQL 8.0 - Database",
            "Apache 2.4 - Web Server",
            "XAMPP - Environment"
        ]),
        (10.5, 7.5, 4.5, 3.5, "Security", '#f3e5f5', [
            "CSRF Token Protection",
            "Bcrypt Password Hash",
            "PDO Prepared Stmt",
            "Audit Trail Logging"
        ]),
        (0.5, 4, 4.5, 3, "Core Modules", '#fff3e0', [
            "Authentication",
            "Document Management",
            "Review Workflow",
            "Notifications"
        ]),
        (5.5, 4, 4.5, 3, "Database Tables", '#fff9c4', [
            "users", "departments",
            "documents", "ph_documents",
            "requirements", "audit_trail"
        ]),
        (10.5, 4, 4.5, 3, "Deployment", '#eceff1', [
            "On-Premise Server",
            "Windows + XAMPP",
            "Local File Storage",
            "Gmail SMTP"
        ]),
    ]
    
    for x, y, w, h, title, fc, items in sections:
        box = FancyBboxPatch((x, y), w, h, boxstyle="round,pad=0.05",
                           facecolor=fc, edgecolor='#333', linewidth=2)
        ax.add_patch(box)
        ax.text(x+w/2, y+h-0.4, title, ha='center', fontsize=12, fontweight='bold')
        
        for j, item in enumerate(items):
            ax.text(x+0.3, y+h-0.8-j*0.5, f"• {item}", fontsize=9)
    
    # Bottom section - Key Stats
    stats_box = FancyBboxPatch((0.5, 0.5), 14.5, 3, boxstyle="round,pad=0.05",
                          facecolor='#263238', edgecolor='#4fc3f7', linewidth=2)
    ax.add_patch(stats_box)
    ax.text(8, 3.2, "Key Components & Specifications", ha='center', 
           fontsize=13, fontweight='bold', color='white')
    
    stats = [
        ("Authentication: Session-based with RBAC", "File Upload: 100MB max, PDF/DOC/IMG", "Workflow: Multi-level (PH → Admin)"),
        ("Notifications: In-App + Email", "Versioning: Document Control", "Export: CSV Analytics"),
    ]
    
    for j, row in enumerate(stats):
        for i, text in enumerate(row):
            ax.text(1 + i*5, 2.5-j*0.5, text, fontsize=9, color='#81d4fa')
    
    plt.tight_layout()
    plt.savefig('architecture_summary.png', dpi=150, bbox_inches='tight',
               facecolor='white', edgecolor='none')
    print("Created: architecture_summary.png")
    plt.close()

def main():
    print("Generating System Architectural Design Diagrams...")
    print("=" * 50)
    
    draw_high_level_architecture()
    draw_system_components()
    draw_infrastructure()
    draw_security_architecture()
    draw_data_flow()
    draw_workflow()
    create_summary_image()
    
    print("=" * 50)
    print("All diagrams generated successfully!")
    print("Output files:")
    print("  - architecture_diagram_high_level.png")
    print("  - architecture_diagram_components.png")
    print("  - architecture_diagram_infrastructure.png")
    print("  - architecture_diagram_security.png")
    print("  - architecture_diagram_data_flow.png")
    print("  - architecture_diagram_workflow.png")
    print("  - architecture_summary.png")

if __name__ == '__main__':
    main()